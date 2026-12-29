import csv
import json
import os
import re
import subprocess
import sys
import tempfile
from pathlib import Path

from PIL import Image, ImageOps


MAX_IMAGE_PIXELS = 40_000_000
MAX_IMAGE_SIDE = 8000
MAX_OCR_TEXT = 50000
TESSERACT_TIMEOUT_SECONDS = 20


def parse_region(value: str, width: int, height: int) -> tuple[int, int, int, int]:
    try:
        left, top, region_width, region_height = (float(part) for part in value.split(","))
    except (ValueError, TypeError) as error:
        raise ValueError("OPENEMR_OCR_REGION must be normalized x,y,width,height values.") from error

    if (
        not all(0 <= part <= 1 for part in (left, top, region_width, region_height))
        or region_width == 0
        or region_height == 0
        or left + region_width > 1
        or top + region_height > 1
    ):
        raise ValueError("OPENEMR_OCR_REGION coordinates must describe a non-empty image area.")

    x1 = round(left * width)
    y1 = round(top * height)
    x2 = min(width, round((left + region_width) * width))
    y2 = min(height, round((top + region_height) * height))
    if x2 <= x1 or y2 <= y1:
        raise ValueError("OPENEMR_OCR_REGION must cover at least one pixel in both dimensions.")
    return x1, y1, x2, y2


def _projection_score(image: Image.Image, angle: float) -> float:
    rotated = image.rotate(angle, expand=True, fillcolor=255)
    pixels = rotated.convert("L").point(lambda value: 1 if value < 180 else 0)
    counts = [0] * rotated.height
    for index, value in enumerate(pixels.tobytes()):
        counts[index // rotated.width] += value

    mean = sum(counts) / max(1, len(counts))
    return sum((count - mean) ** 2 for count in counts) / max(1, len(counts))


def _deskew(image: Image.Image) -> tuple[Image.Image, bool]:
    sample = image.copy()
    sample.thumbnail((300, 300))
    baseline = _projection_score(sample, 0)
    best_angle = 0.0
    best_score = baseline
    for angle_step in range(-8, 9):
        if angle_step == 0:
            continue
        angle = angle_step * 0.5
        score = _projection_score(sample, angle)
        if score > best_score:
            best_angle = angle
            best_score = score

    if best_angle == 0 or best_score < baseline * 1.08:
        return image, False
    return image.rotate(best_angle, expand=True, fillcolor=255), True


def _trim_margins(image: Image.Image) -> Image.Image:
    ink = ImageOps.invert(image).point(lambda value: 255 if value > 35 else 0)
    bounds = ink.getbbox()
    if bounds is None:
        return image

    left, top, right, bottom = bounds
    padding_x = max(8, round(image.width * 0.02))
    padding_y = max(8, round(image.height * 0.02))
    bounds = (
        max(0, left - padding_x),
        max(0, top - padding_y),
        min(image.width, right + padding_x),
        min(image.height, bottom + padding_y),
    )
    if bounds == (0, 0, image.width, image.height):
        return image
    return image.crop(bounds)


def enhance_image(image: Image.Image) -> tuple[Image.Image, str]:
    enhanced = ImageOps.autocontrast(image.convert("L"))
    enhanced, deskewed = _deskew(enhanced)
    enhanced = _trim_margins(enhanced)
    operations = ["grayscale", "contrast", "margin crop"]
    longest_side = max(enhanced.size)
    if longest_side < 2400:
        scale = min(2.0, 2400 / longest_side)
        if scale > 1:
            enhanced = enhanced.resize(
                (round(enhanced.width * scale), round(enhanced.height * scale)),
                Image.Resampling.LANCZOS,
            )
            operations.append("upscale")

    if deskewed:
        operations.append("deskew")
    return enhanced, ", ".join(operations)


def prepare_images(image_path: str) -> tuple[Image.Image, Image.Image, str]:
    with Image.open(image_path) as source:
        oriented = ImageOps.exif_transpose(source)
        width, height = oriented.size
        if width < 1 or height < 1 or width > MAX_IMAGE_SIDE or height > MAX_IMAGE_SIDE:
            raise ValueError("Image dimensions are outside the supported range.")
        if width * height > MAX_IMAGE_PIXELS:
            raise ValueError("Image pixel count is outside the supported range.")
        if "A" in oriented.getbands():
            background = Image.new("RGBA", oriented.size, "white")
            original = Image.alpha_composite(background, oriented.convert("RGBA")).convert("RGB")
        else:
            original = oriented.convert("RGB")

    enhanced, enhancement_method = enhance_image(original)
    return original, enhanced, enhancement_method


def _tesseract_command() -> str:
    configured = os.getenv("OPENEMR_TESSERACT_PATH", "").strip()
    if configured:
        return configured
    win_default = r"C:\Program Files\Tesseract-OCR\tesseract.exe"
    if os.name == "nt" and os.path.isfile(win_default):
        return win_default
    return "tesseract"


def _run_tesseract(image_path: str, psm: int) -> dict:
    try:
        completed = subprocess.run(
            [
                _tesseract_command(),
                image_path,
                "stdout",
                "-l",
                "eng",
                "--psm",
                str(psm),
                "tsv",
            ],
            capture_output=True,
            text=True,
            encoding="utf-8",
            errors="replace",
            timeout=TESSERACT_TIMEOUT_SECONDS,
            check=False,
        )
    except subprocess.TimeoutExpired as error:
        raise RuntimeError(f"Tesseract timed out while testing page segmentation mode {psm}.") from error
    except OSError as error:
        raise RuntimeError("Could not start the configured Tesseract executable.") from error

    if completed.returncode != 0:
        detail = completed.stderr.strip()[:500]
        raise RuntimeError("Tesseract failed." + (f" {detail}" if detail else ""))
    return parse_tsv(completed.stdout)


def parse_tsv(tsv: str) -> dict:
    rows = csv.DictReader(tsv.splitlines(), delimiter="\t")
    lines: dict[tuple[str, str, str, str, str], list[str]] = {}
    confidences = []
    for row in rows:
        token = (row.get("text") or "").strip()
        try:
            confidence = float(row.get("conf", "-1"))
        except ValueError:
            continue
        if not token or confidence < 0:
            continue
        key = tuple(row.get(name, "") for name in (
            "page_num",
            "block_num",
            "par_num",
            "line_num",
            "word_num",
        ))
        lines.setdefault(key[:4], []).append(token)
        confidences.append(confidence)

    text = "\n".join(" ".join(words) for words in lines.values())
    return {
        "text": text[:MAX_OCR_TEXT],
        "confidence": sum(confidences) / len(confidences) if confidences else 0.0,
        "word_count": len(confidences),
    }


def _looks_like_patient_label(text: str) -> bool:
    normalized = re.sub(r"[^a-z]", "", text.lower())
    return "patient" in normalized or "patentname" in normalized


def _write_temporary_image(image: Image.Image, directory: str, name: str) -> str:
    path = os.path.join(directory, name + ".png")
    image.save(path, format="PNG")
    return path


def extract_ocr(image_path: str) -> dict:
    original, enhanced, enhancement_method = prepare_images(image_path)
    candidates = []
    with tempfile.TemporaryDirectory(prefix="openemr-ocr-") as directory:
        sources = [
            ("original", _write_temporary_image(original, directory, "original")),
            ("enhanced", _write_temporary_image(enhanced, directory, "enhanced")),
        ]
        region_config = os.getenv("OPENEMR_OCR_REGION", "").strip()
        if region_config:
            bounds = parse_region(region_config, original.width, original.height)
            region, _ = enhance_image(original.crop(bounds))
            sources.append(("configured region", _write_temporary_image(region, directory, "region")))

        errors = []
        variants_tested = 0
        for source_name, source_path in sources:
            for psm in (6, 11):
                variants_tested += 1
                try:
                    result = _run_tesseract(source_path, psm)
                except RuntimeError as error:
                    errors.append(str(error))
                    continue
                if not result["text"].strip():
                    errors.append("Tesseract returned no readable words.")
                    continue
                result["method"] = f"{source_name}, PSM {psm}"
                result["score"] = result["confidence"] + min(result["word_count"], 40) * 0.1
                if source_name == "configured region" and _looks_like_patient_label(result["text"]):
                    result["score"] += 10
                candidates.append(result)

    if not candidates:
        detail = errors[0] if errors else "Tesseract returned no readable words."
        raise RuntimeError(detail)

    best = max(candidates, key=lambda candidate: candidate["score"])
    method = best["method"]
    if method.startswith("enhanced"):
        method += f" ({enhancement_method})"
    return {
        "text": best["text"],
        "confidence": round(best["confidence"], 1),
        "method": method,
        "variants_tested": variants_tested,
        "variants_failed": len(errors),
    }


def main() -> int:
    if len(sys.argv) != 2:
        print("Usage: ocr_pipeline.py IMAGE_PATH", file=sys.stderr)
        return 2
    try:
        result = extract_ocr(sys.argv[1])
        json.dump(result, sys.stdout, ensure_ascii=True)
        return 0
    except Exception as error:
        print(f"Local OCR failed: {error}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    sys.exit(main())
