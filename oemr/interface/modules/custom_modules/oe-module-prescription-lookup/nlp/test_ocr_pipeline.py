import os
import tempfile
import unittest
from unittest.mock import patch

from PIL import Image, ImageDraw

from ocr_pipeline import _deskew, enhance_image, extract_ocr, parse_region, parse_tsv


class OcrPipelineTest(unittest.TestCase):
    def test_parse_region_uses_normalized_coordinates(self):
        self.assertEqual(parse_region("0.1,0.2,0.5,0.4", 1000, 500), (100, 100, 600, 300))

    def test_parse_region_rejects_out_of_bounds_values(self):
        with self.assertRaises(ValueError):
            parse_region("0.8,0.2,0.5,0.4", 1000, 500)

    def test_parse_region_rejects_subpixel_crop(self):
        with self.assertRaises(ValueError):
            parse_region("0,0,0.001,0.001", 100, 100)

    def test_tsv_parser_returns_text_and_mean_word_confidence(self):
        tsv = (
            "level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext\n"
            "5\t1\t1\t1\t1\t1\t10\t10\t20\t10\t80\tPatient\n"
            "5\t1\t1\t1\t1\t2\t35\t10\t20\t10\t60\tName\n"
        )
        result = parse_tsv(tsv)
        self.assertEqual(result["text"], "Patient Name")
        self.assertEqual(result["confidence"], 70)
        self.assertEqual(result["word_count"], 2)

    def test_enhancement_upscales_small_images(self):
        image = Image.new("RGB", (200, 100), "white")
        image.paste("black", (20, 20, 40, 40))
        with patch("ocr_pipeline._deskew", side_effect=lambda value: (value, False)):
            with patch("ocr_pipeline._trim_margins", side_effect=lambda value: value):
                enhanced, method = enhance_image(image)

        self.assertEqual(enhanced.mode, "L")
        self.assertGreaterEqual(enhanced.width, image.width)
        self.assertIn("contrast", method)
        self.assertIn("upscale", method)

    def test_deskew_corrects_a_tilted_text_page(self):
        image = Image.new("L", (1000, 700), 255)
        draw = ImageDraw.Draw(image)
        for y in range(50, 650, 55):
            draw.text((50, y), "Patient Name: Sample Patient Date of Birth 1985 04 21", fill=0)

        corrected, changed = _deskew(image.rotate(2.5, expand=True, fillcolor=255))

        self.assertTrue(changed)
        self.assertGreater(corrected.width, 0)
        self.assertGreater(corrected.height, 0)

    def test_ocr_compares_original_and_enhanced_page_modes(self):
        with tempfile.TemporaryDirectory() as directory:
            image_path = os.path.join(directory, "scan.png")
            Image.new("RGB", (400, 300), "white").save(image_path)
            with patch.dict(os.environ, {"OPENEMR_OCR_REGION": ""}):
                with patch("ocr_pipeline._deskew", side_effect=lambda image: (image, False)):
                    with patch(
                        "ocr_pipeline._run_tesseract",
                        side_effect=lambda path, psm: {
                            "text": "Patient Name John Smith",
                            "confidence": 80 if psm == 6 else 90,
                            "word_count": 4,
                        },
                    ):
                        result = extract_ocr(image_path)

        self.assertEqual(result["variants_tested"], 4)
        self.assertEqual(result["variants_failed"], 0)
        self.assertEqual(result["confidence"], 90)
        self.assertEqual(result["method"], "original, PSM 11")

    def test_configured_crop_is_compared_and_selected_when_label_score_is_better(self):
        with tempfile.TemporaryDirectory() as directory:
            image_path = os.path.join(directory, "scan.png")
            Image.new("RGB", (400, 300), "white").save(image_path)

            def fake_ocr(path, _psm):
                is_region = os.path.basename(path).startswith("region")
                return {
                    "text": "Patient Name Sample Person" if is_region else "Document header",
                    "confidence": 81 if is_region else 90,
                    "word_count": 4,
                }

            with patch.dict(os.environ, {"OPENEMR_OCR_REGION": "0.1,0.1,0.8,0.8"}):
                with patch("ocr_pipeline._deskew", side_effect=lambda image: (image, False)):
                    with patch("ocr_pipeline._run_tesseract", side_effect=fake_ocr):
                        result = extract_ocr(image_path)

        self.assertEqual(result["variants_tested"], 6)
        self.assertEqual(result["method"], "configured region, PSM 6")


if __name__ == "__main__":
    unittest.main()
