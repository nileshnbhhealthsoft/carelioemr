import argparse
import csv
import json
import re
import sys
import time
from pathlib import Path

import spacy

from extract_patient_details import extract
from ocr_pipeline import extract_ocr


FIELDS = ("ssn", "first_name", "last_name", "dob")
CSV_COLUMNS = {"image_path", *FIELDS}


def normalize(field: str, value: str) -> str:
    value = value.strip()
    if field == "ssn":
        return re.sub(r"\D", "", value)
    if field in {"first_name", "last_name"}:
        return " ".join(value.casefold().split())
    return value


def evaluate(csv_path: Path, model_name: str) -> dict:
    nlp = spacy.load(model_name)
    nlp.max_length = 50001
    counts = {field: {"correct": 0, "total": 0} for field in FIELDS}
    names_correct = 0
    scans = 0
    elapsed = 0.0
    directory = csv_path.resolve().parent

    with csv_path.open(encoding="utf-8-sig", newline="") as dataset:
        reader = csv.DictReader(dataset)
        if reader.fieldnames is None or not CSV_COLUMNS.issubset(reader.fieldnames):
            raise ValueError("CSV must include image_path, ssn, first_name, last_name, and dob columns.")

        for line_number, row in enumerate(reader, start=2):
            image_value = (row.get("image_path") or "").strip()
            if not image_value:
                raise ValueError(f"CSV row {line_number} has no image_path.")
            image_path = Path(image_value)
            if not image_path.is_absolute():
                image_path = directory / image_path
            started = time.perf_counter()
            ocr_result = extract_ocr(str(image_path))
            prediction = extract(ocr_result["text"], nlp)["fields"]
            elapsed += time.perf_counter() - started
            scans += 1

            name_correct = True
            for field in FIELDS:
                expected = normalize(field, row.get(field) or "")
                actual = normalize(field, prediction.get(field) or "")
                counts[field]["total"] += 1
                counts[field]["correct"] += int(actual == expected)
                if field in {"first_name", "last_name"}:
                    name_correct = name_correct and actual == expected
            names_correct += int(name_correct)

    if scans == 0:
        raise ValueError("The evaluation CSV contains no image rows.")

    return {
        "scans": scans,
        "field_accuracy": {
            field: {
                "correct": counts[field]["correct"],
                "total": counts[field]["total"],
                "percent": round(100 * counts[field]["correct"] / counts[field]["total"], 2),
            }
            for field in FIELDS
        },
        "name_pair_accuracy": {
            "correct": names_correct,
            "total": scans,
            "percent": round(100 * names_correct / scans, 2),
        },
        "average_seconds_per_scan": round(elapsed / scans, 3),
    }


def main() -> int:
    parser = argparse.ArgumentParser(
        description="Evaluate local OCR and extraction against a local, reviewed CSV dataset."
    )
    parser.add_argument("csv_file", type=Path)
    parser.add_argument(
        "--model",
        default="en_core_web_sm",
        help="Installed spaCy model name (default: en_core_web_sm).",
    )
    args = parser.parse_args()
    try:
        report = evaluate(args.csv_file, args.model)
    except Exception as error:
        print(f"OCR evaluation failed: {error}", file=sys.stderr)
        return 1

    json.dump(report, sys.stdout, indent=2)
    print()
    return 0


if __name__ == "__main__":
    sys.exit(main())
