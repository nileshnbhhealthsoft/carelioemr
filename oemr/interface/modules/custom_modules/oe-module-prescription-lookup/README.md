# Patient Detail Lookup

An OpenEMR custom module that uses local OCR to extract patient identifiers from a document and check whether an existing patient record matches. It can also extract explicitly labeled prescription and procedure-order details for review later in the workflow. The initial scan is patient lookup only: order detections are not displayed until an encounter exists. Staff can create patient, encounter, appointment, prescription, and procedure-order records only after review and explicit confirmation; this does not confirm patient identity.

## Install

1. Copy this directory to `interface/modules/custom_modules/oe-module-prescription-lookup`.
2. The module uses local Tesseract OCR, Pillow image preprocessing, and local spaCy NLP. Install Tesseract and Python 3 on the OpenEMR server.
3. Install the NLP/image dependencies and English model using the same Python environment Apache will run. On Windows, for example:
   ```sh
   py -3.14 -m pip install -r interface/modules/custom_modules/oe-module-prescription-lookup/nlp/requirements.txt
   py -3.14 -m spacy download en_core_web_sm
   ```
4. Ensure the Apache/PHP account can run Python and load the spaCy model. If Python is not on that account's `PATH`, set `OPENEMR_NLP_PYTHON` to the full Python executable path. If Tesseract is not on `PATH`, set `OPENEMR_TESSERACT_PATH` to its executable path. Restart Apache after setting environment variables.
5. Sign in as an OpenEMR administrator and open **Admin → System → Modules**.
6. Discover/register **Patient Detail Lookup**.
7. Install the module SQL on first setup, or run the offered SQL upgrade when updating an existing installation. This creates the encrypted correction-feedback table.
8. Enable the module.
9. Open **Reports → Patient Detail Lookup**.

The module accepts JPEG and PNG images up to 8 MB. Images are processed from PHP's temporary upload and are not saved by the module. The local OCR pipeline corrects EXIF orientation, tests the original and an enhanced grayscale/contrast version, trims margins, conditionally deskews and upscales, and compares Tesseract page segmentation modes 6 and 11. The highest-scoring OCR result is used; Tesseract's average word confidence is shown as a review aid, not as confidence in patient identity. Failed variants and low-confidence output are called out for staff review. If OCR or NLP is unavailable, use OpenEMR's standard patient lookup and demographics workflows.

If documents use a consistent layout, `OPENEMR_OCR_REGION` can optionally restrict an extra OCR pass to a normalized crop (`x,y,width,height`, each between 0 and 1), measured against the display-oriented image. For example, `0.05,0.10,0.90,0.50` selects the upper middle 90% by 50%. Configure this only when the crop consistently contains the identifiers needed for lookup; full-page OCR is still compared, but the selected crop can omit details outside it.

The NLP stage uses spaCy's general English named-entity model to identify a person name in a patient-labeled context, including standalone `Name` labels, common variants such as `Patient Name` and `Name of Patient`, and common OCR label errors such as `Patentname`. It supports table-style text where the name follows the label on a later line, and does not mistake a `Patient Details` section heading for the patient's name. It recognizes `DOB`, `D.O.B.`, `date of birth`, and a constrained set of common OCR variants for date-of-birth labels. In numeric date values, common OCR confusions (`O`→`0`, `I`/`l`→`1`, `S`→`5`, and `B`→`8`) are corrected before validation. Slash dates default to day/month/year (`DMY`), appropriate for the sample documents; set `OPENEMR_NLP_DATE_ORDER=MDY` for a consistently month/day/year source, or `AUTO` to leave inherently ambiguous slash dates blank for staff review. Configure this according to the document source's known date convention. SSNs and dates are checked with deterministic validation. It is not a custom-trained medical model, and it cannot reliably repair every OCR error. `OPENEMR_NLP_MODEL` can point to a compatible local spaCy model. NLP runs locally and receives OCR text through a subprocess; no OCR text is sent to an external service.

The local parser also extracts explicitly labeled demographics such as title, name parts, preferred/birth names, birth sex, gender identity, sex, sexual orientation, pronouns, external ID, license/ID, marital status, user-defined value, billing note, and previous names. Select-list labels are matched to the site's active OpenEMR options; ambiguous or unmatched options are left blank with the extracted text shown for staff review. Previous names are saved through OpenEMR's name-history service. An SSN with an invalid range, such as one beginning with `000`, is deliberately rejected and left blank.

Prescription details are extracted only from clearly labeled lines. To make a prescription readable, include these fields in the document (one `Label: value` per line):

- Medication name (or `Medication`, `Drug`, or `Rx`)
- Strength
- Dose
- Route
- Frequency
- Duration
- Quantity
- Refills
- Prescription date (prefer ISO `YYYY-MM-DD` to avoid date-order ambiguity)
- Prescriber
- Pharmacy
- Instructions (or `SIG` / `Directions`)

Medication name is required for detection. The first patient lookup scan does not display prescription detections, but it does show the raw OCR text for review; after an encounter exists, staff can review the extracted values, correct them, and must provide a medication name plus a dose and frequency or complete instructions before saving. Saving requires `patients/rx` write/add-only access and an assigned provider account. It creates an active internal prescription record attributed to the logged-in provider; the document prescriber, pharmacy, and prescription date are retained as notes. It does not resolve a drug from the catalog, transmit to a pharmacy, or automatically make the document's prescriber the OpenEMR ordering provider. Verify the patient and every medication detail against the source before confirming.

When using the staged patient order workflow, the prescription is reviewed after an encounter exists and is linked to that encounter. It is still an internal prescription attributed to the logged-in provider, not a pharmacy transmission. The standalone prescription flow can also offer **Save prescription and create appointment** to users with appointment-creation access; the prescription is saved first, and a failed appointment can be retried without creating a duplicate prescription.

Procedure-order details are extracted only from clearly labeled lines and are not separately displayed during the initial patient lookup; the raw OCR text is shown for review. Useful labels include procedure/test name and code, diagnosis, ordering provider, laboratory, order/request/collection dates, priority, specimen details, fasting, clinical history, and patient instructions. Use ISO dates (`YYYY-MM-DD`) where possible.

If the automatic patient lookup finds no match, the first name, last name, and date of birth are prefilled in an editable manual search. Staff can correct OCR or spelling errors and search again. The new-patient creation form is offered only after the manual search also finds no patient.

The guided workflow is available from a confirmed patient match or after creating a patient. Its steps are:

1. Review the appointment date shown with the selected patient. Clicking **Create appointment** saves it and redirects to the encounter step; the default provider and service location are used, and the earliest available time is selected if the scan has no time. **Continue without appointment** is also available.
2. Separately choose whether to create an encounter now. If the appointment was scheduled, its date, provider, and location are used. Otherwise, enter the encounter date, reason, provider, location, and category. Defer encounter creation if the patient is not being seen and an order-only encounter is not authorized.
3. After the encounter is created or reused, review the scanned prescription and procedure details independently. If either order is missing, upload its document at this step; the workflow keeps the selected patient and encounter and asks staff to confirm that the document belongs to that patient. Any patient identifiers detected on the additional document must match the selected chart.

Prescription review creates an internal prescription linked to the encounter; it does not transmit to a pharmacy. Procedure review opens OpenEMR's standard Procedure Order form with available values prefilled. A procedure is selected automatically only when its code exactly matches one active entry in the matched laboratory catalog; otherwise staff must choose the correct catalog item. Review all values and save the order in the standard form. Scanning does not save or transmit the procedure order.

When staff correct an extracted first or last name, the optional **Remember corrected name spelling** checkbox in manual search or the name correction options on the update and new-patient review forms can save the mapping. Manual-search corrections are saved only if the search finds a patient. Exact first/last-name mappings are stored encrypted in the local OpenEMR database; the options are unchecked by default. A later exact repeat with OCR confidence of at least 65 can apply a saved name correction before lookup, and staff must still review the fields and verify candidates in the chart. SSN and date of birth are not remembered. Below the OCR confidence threshold, saved corrections are not applied, although the automatic lookup still runs and all patient updates require explicit review and confirmation. The image and full OCR text are not retained, and this feature does not train or modify the spaCy model. To remove saved mappings, run `sql/uninstall.sql` only when removing this module; that permanently deletes the feedback table.

For production, build a local test set of representative synthetic or approved de-identified scans and keep some scans separate for final validation. Copy `nlp/ocr-evaluation-template.csv`, add relative or absolute image paths and the expected fields, then run:

```sh
py -3.14 interface/modules/custom_modules/oe-module-prescription-lookup/nlp/evaluate_ocr.py path\to\your-evaluation.csv
```

The report contains exact per-field and first/last-name-pair accuracy plus average scan time; it does not print patient values or save images/OCR text. Keep the CSV and scans local and protected. Compare changes on the same dataset and validate on the held-out scans before production use. A custom-trained model requires an adequately sized, accurately labeled dataset and independent validation; this module does not include one.

## Matching and privacy

After a scan, an exact SSN (`patient_data.ss`) is used when provided; common spaces, periods, and hyphens are ignored when matching. Otherwise, an exact first and last name are required; date of birth is optional and narrows the results when provided. Name-only searches can return multiple candidates, so staff must verify records in the patient chart. SSNs are masked in lookup results. An **Update** action opens a review form containing only fields extracted from the scan; staff must explicitly save the reviewed values. The selected patient is rechecked against the scan and the user's demographics and squad permissions before saving. The page never chooses a patient, and never creates or updates a patient without staff confirmation.

If no candidate matches, staff with patient-create permission can review the enabled fields in the site's demographics **Who** section, then choose **Yes, create new patient** or **No, do not create**. Parsed demographic values are prefilled where available, including list options when the extracted label maps unambiguously to an active option. The module checks again immediately before creation and saves supported Who fields through OpenEMR's patient service. Special fields managed separately by OpenEMR are completed from the chart after creation, except previous names, which are saved through OpenEMR's name-history service. A successful creation is audited and links to the new chart. Nothing is created automatically, and the lookup does not confirm patient identity.

SSNs are highly sensitive information; use synthetic data for testing and follow the organization's policies for patient detail documents and patient information. Saved correction mappings contain patient values, even though they are encrypted, and must be protected and retained according to the organization's policies.