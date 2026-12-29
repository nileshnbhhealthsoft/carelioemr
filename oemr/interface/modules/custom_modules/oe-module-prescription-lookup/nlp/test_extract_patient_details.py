import unittest
from unittest.mock import patch

import spacy

from extract_patient_details import extract


class PatientDetailsNlpTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.nlp = spacy.load("en_core_web_sm")

    def test_extracts_labeled_name_iso_dob_and_ssn(self):
        result = extract(
            "Patient Name: John Smith\nDOB: 1985-04-21\nSSN: 123-45-6789",
            self.nlp,
        )

        self.assertEqual(
            result["fields"],
            {
                "ssn": "123456789",
                "first_name": "John",
                "last_name": "Smith",
                "dob": "1985-04-21",
            },
        )
        self.assertEqual(result["warnings"], [])

    def test_extracts_who_demographics_from_labeled_document(self):
        text = """Patient Demographics
Date: 13/11/2026
Title: Mr.
First Name: Rohan
Middle Name: Kumar
Last Name: Verma
Name Suffix: Jr.
Preferred Name: Ronny
Birth First Name: Rohan
Birth Middle Name: Kumar
Birth Last Name: Sharma
DOB: 14/03/1992
Birth Sex: Male
Gender Identity: Identifies as Male
Sex: Male
Sexual Orientation: Straight
Pronouns: He/Him
External ID: EXT-10045
$.S.: 000-12-3456
License/ID: DL-SAMPLE-0042
Marital Status: Married
User Defined: Blood O+, Ward 3, Ref: Self, VIP: No
Billing Note: Self-pay, cash at counter
Previous Names: Rohan Kumar Sharma"""

        result = extract(text, self.nlp)

        self.assertEqual(result["fields"]["first_name"], "Rohan")
        self.assertEqual(result["fields"]["middle_name"], "Kumar")
        self.assertEqual(result["fields"]["last_name"], "Verma")
        self.assertEqual(result["fields"]["dob"], "1992-03-14")
        self.assertEqual(result["fields"]["title"], "Mr.")
        self.assertEqual(result["fields"]["gender_identity"], "Identifies as Male")
        self.assertEqual(result["fields"]["sex_identified"], "Male")
        self.assertEqual(result["fields"]["sexual_orientation"], "Straight")
        self.assertEqual(result["fields"]["pronoun"], "He/Him")
        self.assertEqual(result["fields"]["pubpid"], "EXT-10045")
        self.assertEqual(result["fields"]["drivers_license"], "DL-SAMPLE-0042")
        self.assertEqual(result["fields"]["status"], "Married")
        self.assertEqual(result["fields"]["genericval1"], "Blood O+, Ward 3, Ref: Self, VIP: No")
        self.assertEqual(result["fields"]["billing_note"], "Self-pay, cash at counter")
        self.assertEqual(result["fields"]["previous_names"], "Rohan Kumar Sharma")
        self.assertEqual(result["fields"]["ssn"], "")
        self.assertEqual(result["status"]["ssn"], "invalid")

    def test_extracts_name_from_patient_details_table(self):
        text = """Dr. Ananya Mehta, MBBS, MD
Paediatrician : Reg. No. SAMPLE-12345
Sunrise Child Care Clinic : 12 MG Road, Indore: Phone: +91 98765 43210 : Email:
clinic@example.com
Patient Details
Field
Details
Patient Name
Priyanshu Soni
Date of Birth
05-11-2026
Age / Gender
5 days / Male
Date of Visit
10/11/2026"""

        result = extract(text, self.nlp)

        self.assertEqual(result["fields"]["first_name"], "Priyanshu")
        self.assertEqual(result["fields"]["last_name"], "Soni")
        self.assertEqual(result["fields"]["dob"], "2026-11-05")

    def test_extracts_name_and_dob_short_labels_from_prescription_layout(self):
        text = (
            "Name: Priyanshu Soni Date: 10/11/2026\n"
            "DOB: 05/11/2026 Age: 5 days Sex: M"
        )
        with patch.dict("os.environ", {"OPENEMR_NLP_DATE_ORDER": "DMY"}):
            result = extract(text, self.nlp)

        self.assertEqual(result["fields"]["first_name"], "Priyanshu")
        self.assertEqual(result["fields"]["last_name"], "Soni")
        self.assertEqual(result["fields"]["dob"], "2026-11-05")
        self.assertEqual(result["status"]["dob"], "candidate")

    def test_extracts_name_without_patient_prefix(self):
        result = extract("Name Priyanshu Soni\nDOB: 1985-04-21", self.nlp)

        self.assertEqual(result["fields"]["first_name"], "Priyanshu")
        self.assertEqual(result["fields"]["last_name"], "Soni")

    def test_recognizes_dotted_dob_label(self):
        result = extract("Name: John Smith\nD.O.B.: 1985-04-21", self.nlp)

        self.assertEqual(result["fields"]["dob"], "1985-04-21")

    def test_corrects_ocr_confusions_in_dob_value(self):
        with patch.dict("os.environ", {}, clear=True):
            result = extract("Name: John Smith\nDate of birth OS/I1/2026", self.nlp)

        self.assertEqual(result["fields"]["dob"], "2026-11-05")
        self.assertEqual(result["status"]["dob"], "candidate")

    def test_preserves_correctly_recognized_slash_dob(self):
        result = extract("Name: John Smith\nDate of birth 29/11/2001", self.nlp)

        self.assertEqual(result["fields"]["dob"], "2001-11-29")
        self.assertEqual(result["status"]["dob"], "candidate")

    def test_leaves_slash_dob_ambiguous_when_auto_order_is_configured(self):
        with patch.dict("os.environ", {"OPENEMR_NLP_DATE_ORDER": "AUTO"}):
            result = extract("Name: John Smith\nDate of birth OS/I1/2026", self.nlp)

        self.assertEqual(result["fields"]["dob"], "")
        self.assertEqual(result["status"]["dob"], "ambiguous")

    def test_uses_configured_mdy_order_for_slash_dob(self):
        with patch.dict("os.environ", {"OPENEMR_NLP_DATE_ORDER": "MDY"}):
            result = extract("Patient Name: John Smith\nDOB: 05/11/1985", self.nlp)

        self.assertEqual(result["fields"]["dob"], "1985-05-11")
        self.assertEqual(result["status"]["dob"], "candidate")

    def test_uses_date_on_line_after_dob_label(self):
        result = extract("Patient Name: John Smith\nDOB:\n1985-04-21", self.nlp)

        self.assertEqual(result["fields"]["dob"], "1985-04-21")

    def test_rejects_invalid_ssn_pattern(self):
        result = extract("Patient Name: John Smith\nSSN: 666-12-1234", self.nlp)

        self.assertEqual(result["fields"]["ssn"], "")
        self.assertEqual(result["status"]["ssn"], "invalid")

    def test_leaves_name_blank_when_patient_line_has_multiple_people(self):
        result = extract("Patient Name: John Smith and Mary Jones\nDOB: 1985-04-21", self.nlp)

        self.assertEqual(result["fields"]["first_name"], "")
        self.assertEqual(result["fields"]["last_name"], "")
        self.assertEqual(result["status"]["name"], "ambiguous")

    def test_recognizes_ocr_typos_in_patient_and_dob_labels(self):
        text = """Dr. Ananya Mehta Sunrise oe core eine
Mas, MD (Paediatrics) sovon7es 42210
fog No SAMPLE-2345 cinie@erampla.com
Mon-Sat-10 am 2 pm, $8 pm

Patentname Priyanshu Soni cae 10/11/2026
pateot inn 05/11/2026 toe S days sex M
Routine newborn check-up — healthy, feeding well. No
complaints.
R 1. Vit. D3 drops — 400 ID

I ml once daily COD) x till next review

by mouth / on nipple before feed
= Exclusive breastfeeding on demand (8-12 feeds/day)
= Keep baby warm; cord stump clean & dry
= Come back earlier if Fever, poor feeding or yellow skin
rotow-up 19/11/2026 — 2 wh check-up + vaccines

De Ananya Menta
‘Sinai"""

        with patch.dict("os.environ", {"OPENEMR_NLP_DATE_ORDER": "DMY"}):
            result = extract(text, self.nlp)

        self.assertEqual(result["fields"]["first_name"], "Priyanshu")
        self.assertEqual(result["fields"]["last_name"], "Soni")
        self.assertEqual(result["fields"]["dob"], "2026-11-05")


if __name__ == "__main__":
    unittest.main()
