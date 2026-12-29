import json
import os
import re
import sys
from datetime import date
from difflib import SequenceMatcher

import spacy


MAX_TEXT_LENGTH = 50000
PATIENT_LABEL = re.compile(
    r"^\s*(?:name\s+of\s+patient|patient(?:\s*name)?|pt\.?\s*name|name)\s*[:#-]?\s*(.*)$",
    re.IGNORECASE,
)
PATIENT_LABEL_ALIASES = ("patient", "patientname", "ptname", "name", "nameofpatient")
DOB_LABEL = re.compile(
    r"\b(?:D\.?\s*O\.?\s*B\.?|date\s+of\s+birth|birth\s+date|pate\s+of\s+binn|pateot\s+inn)\b",
    re.IGNORECASE,
)
DOB_LABEL_ALIASES = ("dob", "dateofbirth", "birthdate", "pateofbinn", "pateotinn")
DATE_DIGIT = r"0-9OoIiLlSsBb"
DATE_VALUE = re.compile(
    rf"(?<![A-Za-z0-9])"
    rf"([{DATE_DIGIT}]{{4}}[-/] [{DATE_DIGIT}]{{1,2}}[-/] [{DATE_DIGIT}]{{1,2}}"
    rf"|[{DATE_DIGIT}]{{1,2}}[/-][{DATE_DIGIT}]{{1,2}}[/-][{DATE_DIGIT}]{{4}})"
    rf"(?![A-Za-z0-9])",
    re.VERBOSE,
)
SSN_VALUE = re.compile(
    r"\b(?:SSN|social\s+security(?:\s+(?:number|no\.?))?)\b"
    r"\s*[:#-]?\s*(\d(?:[\s.-]*\d){8})(?![\s.-]*\d)",
    re.IGNORECASE,
)
TITLE = re.compile(r"^(?:dr|mr|mrs|ms|miss)\.?\s+", re.IGNORECASE)
NAME_TOKEN = re.compile(r"[^\W\d_]+(?:[-'][^\W\d_]+)*", re.UNICODE)
NAME_TAIL_LABEL = re.compile(
    r"\b(?:DOB|date\s+of\s+birth|birth\s+date|SSN|social\s+security|date|age|sex|gender)\b"
    r"\s*[:#-]?.*$",
    re.IGNORECASE,
)


def normalized_label(value: str) -> str:
    return re.sub(r"[^a-z]", "", value.lower())


WHO_FIELD_ALIASES = {
    "title": {"title"},
    "first_name": {"firstname", "first"},
    "middle_name": {"middlename", "middle"},
    "last_name": {"lastname", "last"},
    "suffix": {"namesuffix", "suffix"},
    "preferred_name": {"preferredname"},
    "birth_fname": {"birthfirstname", "birthfname"},
    "birth_mname": {"birthmiddlename", "birthmname"},
    "birth_lname": {"birthlastname", "birthlname"},
    "birth_sex": {"birthsex", "sexatbirth"},
    "gender_identity": {"genderidentity"},
    "sex_identified": {"sex"},
    "sexual_orientation": {"sexualorientation"},
    "pronoun": {"pronoun", "pronouns"},
    "pubpid": {"externalid", "externalidentifier"},
    "drivers_license": {"licenseid", "driverslicense", "driverlicense", "stateid"},
    "status": {"maritalstatus"},
    "billing_note": {"billingnote"},
    "genericval1": {"userdefined", "userdefinedfield"},
    "previous_names": {"previousnames"},
}


def extract_who_fields(text: str) -> dict[str, str]:
    fields = {}
    for line in text.splitlines():
        label_value = re.match(r"^\s*([^:]{1,60})\s*:\s*(.*?)\s*$", line)
        if not label_value:
            continue

        label = normalized_label(label_value.group(1))
        value = label_value.group(2).strip()
        if not value:
            continue

        for field, aliases in WHO_FIELD_ALIASES.items():
            if label in aliases:
                fields[field] = value
                break
        else:
            if label in {"s", "ss", "ssn", "socialsecurity", "socialsecuritynumber", "socialsecurityno"}:
                if re.fullmatch(r"\d(?:[\s.-]*\d){8}", value):
                    fields["ssn"] = re.sub(r"\D", "", value)

    if fields.get("genericval1"):
        fields["genericname1"] = "User Defined"

    return fields


def fuzzy_label_prefix(line: str, aliases: tuple[str, ...]) -> tuple[int, int] | None:
    for end in range(1, min(len(line), 24) + 1):
        if end < len(line) and line[end].isalnum():
            continue
        candidate = normalized_label(line[:end])
        if not candidate:
            continue
        for alias in aliases:
            similarity = SequenceMatcher(None, candidate, alias).ratio()
            if candidate == alias or (len(alias) >= 8 and similarity >= 0.88):
                return 0, end
    return None


def find_patient_label(line: str) -> tuple[int, str] | None:
    if normalized_label(line) in {"patientdetail", "patientdetails"}:
        return None

    match = PATIENT_LABEL.match(line)
    if match:
        return match.start(1), match.group(1)

    fuzzy_match = fuzzy_label_prefix(line.lstrip(), PATIENT_LABEL_ALIASES)
    if fuzzy_match is None:
        return None

    leading_space = len(line) - len(line.lstrip())
    end = leading_space + fuzzy_match[1]
    content_start = end
    while content_start < len(line) and (line[content_start].isspace() or line[content_start] in ":#-"):
        content_start += 1
    return content_start, line[content_start:]


def extract_patient_name(text: str, document) -> tuple[dict[str, str], str]:
    lines = text.splitlines()
    patient_line = None
    content_start = None
    for index, line in enumerate(lines):
        label = find_patient_label(line)
        if label:
            patient_line = index
            content_start = label[0]
            has_content = bool(label[1].strip())
            if has_content:
                break
            for next_index in range(index + 1, len(lines)):
                candidate = lines[next_index].strip()
                if not candidate or normalized_label(candidate) in {"field", "fields", "details"}:
                    continue
                if DOB_LABEL.search(candidate) or re.match(
                    r"^\s*(?:DOB|SSN|date\s+of\s+visit|age|sex|gender)\b",
                    candidate,
                    re.IGNORECASE,
                ):
                    break
                patient_line = next_index
                content_start = len(lines[next_index]) - len(lines[next_index].lstrip())
                break
            break

    empty = {"first_name": "", "last_name": ""}
    if patient_line is None or content_start is None:
        return empty, "not_found"

    labeled_value = lines[patient_line][content_start:]
    tail_label = NAME_TAIL_LABEL.search(labeled_value)
    if tail_label:
        labeled_value = labeled_value[:tail_label.start()]

    start_offset = sum(len(line) + 1 for line in lines[:patient_line]) + content_start
    end_offset = start_offset + len(labeled_value)
    entities = [
        entity for entity in document.ents
        if (
            entity.label_ == "PERSON"
            or (entity.label_ == "ORG" and entity.start_char < start_offset)
        )
        and entity.start_char < end_offset
        and entity.end_char > start_offset
    ]
    if len(entities) > 1:
        return empty, "ambiguous"

    if entities:
        entity = entities[0]
        name = document.text[max(entity.start_char, start_offset):min(entity.end_char, end_offset)]
        name = TITLE.sub("", name.strip()).strip(" \t,;:.")
        parts = name.split()
        if len(parts) < 2:
            return empty, "not_found"

        return {"first_name": parts[0], "last_name": parts[-1]}, "candidate"

    labeled_value = labeled_value.strip()
    if re.search(r"\b(?:and|&)\b", labeled_value, re.IGNORECASE):
        return empty, "ambiguous"
    labeled_value = NAME_TAIL_LABEL.sub("", labeled_value)
    labeled_value = DATE_VALUE.sub("", labeled_value)
    labeled_value = re.sub(r"\s+(?:cae|date)\s*$", "", labeled_value, flags=re.IGNORECASE)
    labeled_value = TITLE.sub("", labeled_value.strip()).strip(" \t,;:.")
    parts = NAME_TOKEN.findall(labeled_value)
    if len(parts) != 2:
        return empty, "not_found"

    return {"first_name": parts[0], "last_name": parts[1]}, "label_candidate"


def normalize_dob(text: str) -> tuple[str, str]:
    labeled_values = []
    lines = text.splitlines()
    for index, line in enumerate(lines):
        label = DOB_LABEL.search(line)
        if not label:
            fuzzy_match = fuzzy_label_prefix(line.lstrip(), DOB_LABEL_ALIASES)
            if fuzzy_match is not None:
                leading_space = len(line) - len(line.lstrip())
                label_end = leading_space + fuzzy_match[1]
                date_match = DATE_VALUE.search(line[label_end:])
                if date_match:
                    labeled_values.append(date_match.group(1))
                    continue
                next_line = next((candidate for candidate in lines[index + 1:] if candidate.strip()), "")
                date_match = DATE_VALUE.search(next_line)
                if date_match:
                    labeled_values.append(date_match.group(1))
                    continue
            continue
        date_match = DATE_VALUE.search(line[label.end():])
        if not date_match:
            next_line = next((candidate for candidate in lines[index + 1:] if candidate.strip()), "")
            date_match = DATE_VALUE.search(next_line)
        if date_match:
            labeled_values.append(date_match.group(1))

    if len(labeled_values) != 1:
        return "", "ambiguous" if labeled_values else "not_found"

    value = normalize_ocr_date(labeled_values[0])
    try:
        if re.fullmatch(r"\d{4}[-/]\d{1,2}[-/]\d{1,2}", value):
            year, month, day = map(int, re.split(r"[-/]", value))
        else:
            first, second, year = map(int, re.split(r"[/-]", value))
            order = os.getenv("OPENEMR_NLP_DATE_ORDER", "DMY").upper()
            if order not in {"AUTO", "DMY", "MDY"}:
                return "", "invalid_configuration"
            if order == "AUTO":
                if first <= 12 and second <= 12 and first != second:
                    return "", "ambiguous"
                order = "DMY" if first > 12 or first == second else "MDY"
            month, day = (first, second) if order == "MDY" else (second, first)

        parsed = date(year, month, day)
    except ValueError:
        return "", "invalid"

    if parsed > date.today():
        return "", "invalid"
    return parsed.isoformat(), "candidate"


def normalize_ocr_date(value: str) -> str:
    corrections = str.maketrans({
        "O": "0", "o": "0",
        "I": "1", "i": "1", "L": "1", "l": "1",
        "S": "5", "s": "5",
        "B": "8", "b": "8",
    })
    return value.translate(corrections)


def extract(text: str, nlp) -> dict:
    text = text.replace("\r\n", "\n").replace("\r", "\n")
    document = nlp(text)
    fields = {"ssn": "", "first_name": "", "last_name": "", "dob": ""}
    who_fields = extract_who_fields(text)
    status = {}

    ssn_matches = SSN_VALUE.findall(text)
    if who_fields.get("ssn"):
        ssn_matches.append(who_fields["ssn"])
    ssn_matches = list(dict.fromkeys(re.sub(r"\D", "", value) for value in ssn_matches))
    if len(ssn_matches) == 1:
        ssn = re.sub(r"\D", "", ssn_matches[0])
        area, group, serial = ssn[:3], ssn[3:5], ssn[5:]
        if area not in {"000", "666"} and int(area) < 900 and group != "00" and serial != "0000":
            fields["ssn"] = ssn
            status["ssn"] = "candidate"
        else:
            status["ssn"] = "invalid"
    else:
        status["ssn"] = "ambiguous" if ssn_matches else "not_found"

    if who_fields.get("first_name") and who_fields.get("last_name"):
        names = {
            "first_name": who_fields["first_name"],
            "last_name": who_fields["last_name"],
        }
        status["name"] = "label_candidate"
    else:
        names, status["name"] = extract_patient_name(text, document)
    fields.update(names)
    fields["dob"], status["dob"] = normalize_dob(text)
    fields.update({key: value for key, value in who_fields.items() if key != "ssn"})

    warnings = []
    for field, field_status in status.items():
        if field_status == "ambiguous":
            warnings.append(f"{field}_ambiguous")
        elif field_status in {"invalid", "invalid_configuration"}:
            warnings.append(f"{field}_{field_status}")

    return {"fields": fields, "status": status, "warnings": warnings}


def main() -> int:
    try:
        request = json.load(sys.stdin)
        text = request.get("text") if isinstance(request, dict) else None
        if not isinstance(text, str) or not text.strip() or len(text) > MAX_TEXT_LENGTH:
            raise ValueError("Input must be non-empty text of at most 50,000 characters.")

        model_name = os.getenv("OPENEMR_NLP_MODEL", "en_core_web_sm")
        nlp = spacy.load(model_name)
        nlp.max_length = MAX_TEXT_LENGTH + 1
        json.dump(extract(text, nlp), sys.stdout, ensure_ascii=True)
        return 0
    except Exception as error:
        print(f"Patient detail NLP failed: {error}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    sys.exit(main())
