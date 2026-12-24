<?php

namespace OpenEMR\Modules\ClinicSetup\Services;

class ClinicSetupService
{
    public static function getSiteId(): string
    {
        $site = '';
        if (!empty($GLOBALS['OE_SITE_DIR']) && is_dir($GLOBALS['OE_SITE_DIR'])) {
            $site = basename(rtrim((string)$GLOBALS['OE_SITE_DIR'], '/\\'));
        }
        if ($site === '') {
            $site = (string)($_SESSION['site_id'] ?? $_GET['site'] ?? 'default');
        }
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', $site);
        return $clean !== '' ? $clean : 'default';
    }

    public static function getSiteDir(): string
    {
        if (!empty($GLOBALS['OE_SITE_DIR']) && is_dir($GLOBALS['OE_SITE_DIR'])) {
            return rtrim((string)$GLOBALS['OE_SITE_DIR'], '/\\');
        }
        return dirname(__DIR__, 6) . DIRECTORY_SEPARATOR . 'sites' . DIRECTORY_SEPARATOR . self::getSiteId();
    }

    public static function ensureSchema(): void
    {
        sqlStatement(
            "CREATE TABLE IF NOT EXISTS `mod_clinic_setup` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `site_id` VARCHAR(100) NOT NULL UNIQUE,
                `clinic_name` VARCHAR(255) DEFAULT NULL,
                `clinic_tagline` VARCHAR(255) DEFAULT NULL,
                `clinic_phone` VARCHAR(64) DEFAULT NULL,
                `clinic_address` VARCHAR(255) DEFAULT NULL,
                `rx_header_text` TEXT DEFAULT NULL,
                `rx_footer_text` TEXT DEFAULT NULL,
                `updated_by` BIGINT DEFAULT NULL,
                `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        sqlStatement(
            "CREATE TABLE IF NOT EXISTS `mod_clinic_template` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `site_id` VARCHAR(100) NOT NULL,
                `template_type` ENUM('prescription', 'pdf_header', 'letterhead', 'signature', 'other') NOT NULL DEFAULT 'prescription',
                `template_name` VARCHAR(255) NOT NULL,
                `file_name` VARCHAR(255) NOT NULL,
                `file_path` VARCHAR(500) NOT NULL,
                `mime_type` VARCHAR(120) DEFAULT NULL,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `uploaded_by` BIGINT DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY `idx_clinic_tpl_site` (`site_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    }

    public static function getLogoSlotMap(): array
    {
        return [
            'login' => [
                'label' => 'Login Page Logo',
                'rel_dir' => 'images/logos/core/login/primary',
                'desc' => 'Displayed on the clinic login screen.',
            ],
            'menu' => [
                'label' => 'Left-Hand / Top Menu Logo',
                'rel_dir' => 'images/logos/core/menu/primary',
                'desc' => 'Displayed in the main EMR navigation bar / left-hand menu.',
            ],
            'portal_login' => [
                'label' => 'Patient Portal Login Logo',
                'rel_dir' => 'images/logos/portal/login/primary',
                'desc' => 'Displayed on the patient portal login page.',
            ],
            'portal_menu' => [
                'label' => 'Patient Portal Header Logo',
                'rel_dir' => 'images/logos/portal/menu/primary',
                'desc' => 'Displayed inside the patient portal header.',
            ],
            'favicon' => [
                'label' => 'Browser Favicon',
                'rel_dir' => 'images/logos/core/favicon',
                'desc' => 'Browser tab icon (ICO or PNG).',
            ],
        ];
    }

    public static function getLogoStatuses(): array
    {
        $siteDir = self::getSiteDir();
        $siteId = self::getSiteId();
        $webRoot = rtrim((string)($GLOBALS['webroot'] ?? '/carelioemr/oemr'), '/');
        $out = [];

        foreach (self::getLogoSlotMap() as $key => $meta) {
            $dir = $siteDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $meta['rel_dir']);
            $candidates = $key === 'favicon'
                ? ['favicon.ico', 'favicon.png', 'favicon.svg']
                : ['logo.svg', 'logo.png', 'logo.jpg'];

            $foundFile = null;
            foreach ($candidates as $cand) {
                if (is_file($dir . DIRECTORY_SEPARATOR . $cand)) {
                    $foundFile = $cand;
                    break;
                }
            }

            $out[$key] = [
                'key' => $key,
                'label' => $meta['label'],
                'desc' => $meta['desc'],
                'rel_dir' => $meta['rel_dir'],
                'file' => $foundFile,
                'url' => $foundFile ? ($webRoot . '/sites/' . rawurlencode($siteId) . '/' . $meta['rel_dir'] . '/' . $foundFile . '?t=' . @filemtime($dir . DIRECTORY_SEPARATOR . $foundFile)) : null,
            ];
        }

        return $out;
    }

    public static function uploadLogo(string $slot, ?array $file): array
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
            return ['success' => false, 'error' => 'Please select a valid image file to upload.'];
        }

        $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        $allowed = ['png', 'svg', 'jpg', 'jpeg', 'ico'];
        if (!in_array($ext, $allowed, true)) {
            return ['success' => false, 'error' => 'Unsupported file format. Allowed: PNG, SVG, JPG, ICO.'];
        }
        if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
            return ['success' => false, 'error' => 'Logo file must be 2 MB or smaller.'];
        }

        $slotMap = self::getLogoSlotMap();
        $targets = ($slot === 'all') ? ['login', 'menu', 'portal_login', 'portal_menu'] : [$slot];
        $siteDir = self::getSiteDir();
        $updated = [];

        foreach ($targets as $targetKey) {
            if (!isset($slotMap[$targetKey])) {
                return ['success' => false, 'error' => 'Invalid logo slot selected.'];
            }
            $targetDir = $siteDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $slotMap[$targetKey]['rel_dir']);
            if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true)) {
                return ['success' => false, 'error' => 'Could not create logo directory: ' . $targetDir];
            }

            if ($targetKey === 'favicon') {
                // OpenEMR Header::getFavIcon() loads favicon.svg first, then favicon.ico
                $baseNames = ['favicon.ico', 'favicon.png', 'favicon.svg'];
                $destName = $ext === 'svg' ? 'favicon.svg' : 'favicon.ico';
                $destPath = $targetDir . DIRECTORY_SEPARATOR . $destName;

                if ($ext === 'ico' || $ext === 'svg') {
                    if (!@copy($file['tmp_name'], $destPath)) {
                        return ['success' => false, 'error' => 'Failed to save favicon to ' . $destPath];
                    }
                } elseif (in_array($ext, ['png', 'jpg', 'jpeg'], true)) {
                    $icoErr = '';
                    if (!self::convertImageToIco($file['tmp_name'], $destPath, $icoErr)) {
                        // Fallback without GD: wrap JPG/PNG as an embedded data-URI SVG (supported by OpenEMR Header::getFavIcon)
                        $raw = @file_get_contents($file['tmp_name']);
                        if ($raw === false || $raw === '') {
                            return ['success' => false, 'error' => $icoErr ?: 'Failed to read uploaded favicon file.'];
                        }
                        $mime = $ext === 'png' ? 'image/png' : 'image/jpeg';
                        $b64 = base64_encode($raw);
                        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
                             . '<image href="data:' . $mime . ';base64,' . $b64 . '" width="64" height="64" preserveAspectRatio="xMidYMid meet"/>'
                             . '</svg>';
                        $destName = 'favicon.svg';
                        $destPath = $targetDir . DIRECTORY_SEPARATOR . $destName;
                        if (@file_put_contents($destPath, $svg) === false) {
                            return ['success' => false, 'error' => 'Failed to save favicon.svg to disk.'];
                        }
                    }
                }

                foreach ($baseNames as $old) {
                    $oldPath = $targetDir . DIRECTORY_SEPARATOR . $old;
                    if (is_file($oldPath) && $old !== $destName) {
                        @unlink($oldPath);
                    }
                }
                $updated[] = $slotMap[$targetKey]['label'];
                continue;
            }

            $baseNames = ['logo.svg', 'logo.png', 'logo.jpg'];
            $destName = $ext === 'svg' ? 'logo.svg' : ($ext === 'jpg' || $ext === 'jpeg' ? 'logo.jpg' : 'logo.png');

            foreach ($baseNames as $old) {
                $oldPath = $targetDir . DIRECTORY_SEPARATOR . $old;
                if (is_file($oldPath) && $old !== $destName) {
                    @unlink($oldPath);
                }
            }

            $destPath = $targetDir . DIRECTORY_SEPARATOR . $destName;
            if (!@copy($file['tmp_name'], $destPath)) {
                return ['success' => false, 'error' => 'Failed to save logo to ' . $destPath];
            }
            $updated[] = $slotMap[$targetKey]['label'];
        }

        return ['success' => true, 'message' => 'Uploaded logo to: ' . implode(', ', $updated) . '. Hard-refresh browser to see changes across OpenEMR.'];
    }

    /**
     * Convert a PNG/JPEG image into a standard 32x32 PNG-encoded .ico file for OpenEMR.
     */
    private static function convertImageToIco(string $sourcePath, string $destPath, string &$errorOut = ''): bool
    {
        $raw = @file_get_contents($sourcePath);
        if ($raw === false || $raw === '') {
            $errorOut = 'Uploaded file could not be read.';
            return false;
        }

        $pngData = null;
        $width = 32;
        $height = 32;

        if (function_exists('imagecreatefromstring')) {
            $src = @imagecreatefromstring($raw);
            if ($src) {
                $dst = imagecreatetruecolor($width, $height);
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                imagefilledrectangle($dst, 0, 0, $width, $height, $transparent);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $width, $height, imagesx($src), imagesy($src));
                imagedestroy($src);

                ob_start();
                imagepng($dst);
                $pngData = ob_get_clean();
                imagedestroy($dst);
            }
        }

        // Fallback without GD: embed raw PNG directly into an ICO container
        if (!$pngData && substr($raw, 0, 8) === "\x89PNG\r\n\x1a\n") {
            $info = @getimagesizefromstring($raw);
            $w = (int)($info[0] ?? 32);
            $h = (int)($info[1] ?? 32);
            $width = ($w >= 256 || $w <= 0) ? 0 : $w;
            $height = ($h >= 256 || $h <= 0) ? 0 : $h;
            $pngData = $raw;
        }

        if (!$pngData) {
            $errorOut = !function_exists('imagecreatefromstring')
                ? 'PHP GD extension is disabled on this server, so JPG cannot be converted. Please upload a .png or .ico file for the favicon.'
                : 'Unsupported or corrupted image file. Please upload a valid .ico, .png, or .jpg file.';
            return false;
        }

        $icoHeader = pack('vvv', 0, 1, 1);
        $icoEntry = pack('CCCCvvVV', $width, $height, 0, 0, 1, 32, strlen($pngData), 22);
        if (@file_put_contents($destPath, $icoHeader . $icoEntry . $pngData) === false) {
            $errorOut = 'Failed to write favicon.ico to disk.';
            return false;
        }
        return true;
    }

    public static function getClinicProfile(): array
    {
        self::ensureSchema();
        $siteId = self::getSiteId();
        $row = sqlQuery("SELECT * FROM `mod_clinic_setup` WHERE `site_id` = ? LIMIT 1", [$siteId]);
        if (!$row) {
            $fac = sqlQuery("SELECT `name`, `phone`, `street` FROM `facility` WHERE `primary_business_entity` = 1 OR `id` > 0 ORDER BY `primary_business_entity` DESC, `id` ASC LIMIT 1");
            return [
                'site_id' => $siteId,
                'clinic_name' => $fac['name'] ?? '',
                'clinic_tagline' => '',
                'clinic_phone' => $fac['phone'] ?? '',
                'clinic_address' => $fac['street'] ?? '',
                'rx_header_text' => '',
                'rx_footer_text' => '',
            ];
        }
        return $row;
    }

    public static function saveClinicProfile(array $data, int $userId): array
    {
        self::ensureSchema();
        $siteId = self::getSiteId();
        $name = trim((string)($data['clinic_name'] ?? ''));
        $tagline = trim((string)($data['clinic_tagline'] ?? ''));
        $phone = trim((string)($data['clinic_phone'] ?? ''));
        $address = trim((string)($data['clinic_address'] ?? ''));
        $rxHeader = trim((string)($data['rx_header_text'] ?? ''));
        $rxFooter = trim((string)($data['rx_footer_text'] ?? ''));

        sqlStatement(
            "INSERT INTO `mod_clinic_setup` (`site_id`, `clinic_name`, `clinic_tagline`, `clinic_phone`, `clinic_address`, `rx_header_text`, `rx_footer_text`, `updated_by`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               `clinic_name` = VALUES(`clinic_name`),
               `clinic_tagline` = VALUES(`clinic_tagline`),
               `clinic_phone` = VALUES(`clinic_phone`),
               `clinic_address` = VALUES(`clinic_address`),
               `rx_header_text` = VALUES(`rx_header_text`),
               `rx_footer_text` = VALUES(`rx_footer_text`),
               `updated_by` = VALUES(`updated_by`)",
            [$siteId, $name, $tagline, $phone, $address, $rxHeader, $rxFooter, $userId]
        );

        // Sync clinic name to OpenEMR globals (login title & browser tab)
        $syncedTargets = ['Clinic Setup profile'];
        if ($name !== '') {
            sqlStatement(
                "INSERT INTO `globals` (`gl_name`, `gl_index`, `gl_value`) VALUES ('openemr_name', 0, ?)
                 ON DUPLICATE KEY UPDATE `gl_value` = VALUES(`gl_value`)",
                [$name]
            );
            $syncedTargets[] = 'Site Title (login & browser tab)';
        }

        // Sync clinic name, phone & address to the primary facility record (Admin -> Clinic -> Facilities & printouts)
        $primaryFac = sqlQuery("SELECT `id` FROM `facility` WHERE `primary_business_entity` = 1 OR `id` > 0 ORDER BY `primary_business_entity` DESC, `id` ASC LIMIT 1");
        if ($primaryFac && !empty($primaryFac['id'])) {
            $facUpdates = [];
            $facParams = [];
            if ($name !== '') {
                $facUpdates[] = "`name` = ?";
                $facParams[] = $name;
            }
            if ($phone !== '') {
                $facUpdates[] = "`phone` = ?";
                $facParams[] = $phone;
            }
            if ($address !== '') {
                $facUpdates[] = "`street` = ?";
                $facParams[] = $address;
            }
            if (!empty($facUpdates)) {
                $facParams[] = (int)$primaryFac['id'];
                sqlStatement(
                    "UPDATE `facility` SET " . implode(', ', $facUpdates) . " WHERE `id` = ?",
                    $facParams
                );
                $syncedTargets[] = 'Primary Facility (Admin -> Clinic -> Facilities)';
            }
        }

        return [
            'success' => true,
            'message' => 'Saved and synced to: ' . implode(', ', $syncedTargets) . '. Refresh the browser to see title changes.',
        ];
    }

    public static function getTemplates(): array
    {
        self::ensureSchema();
        $siteId = self::getSiteId();
        $res = sqlStatement("SELECT * FROM `mod_clinic_template` WHERE `site_id` = ? ORDER BY `id` DESC", [$siteId]);
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function uploadTemplate(array $data, ?array $file, int $userId): array
    {
        self::ensureSchema();
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
            return ['success' => false, 'error' => 'Please select a template file to upload.'];
        }

        $tplName = trim((string)($data['template_name'] ?? ''));
        $tplType = (string)($data['template_type'] ?? 'prescription');
        if (!in_array($tplType, ['prescription', 'pdf_header', 'letterhead', 'signature', 'other'], true)) {
            $tplType = 'other';
        }
        if ($tplName === '') {
            $tplName = pathinfo((string)$file['name'], PATHINFO_FILENAME);
        }

        $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        $allowed = ['pdf', 'docx', 'odt', 'html', 'htm', 'png', 'jpg', 'jpeg', 'svg'];
        if (!in_array($ext, $allowed, true)) {
            return ['success' => false, 'error' => 'Allowed template formats: PDF, DOCX, ODT, HTML, PNG, JPG, SVG.'];
        }

        $siteId = self::getSiteId();
        $siteDir = self::getSiteDir();
        $subDir = in_array($ext, ['docx', 'odt', 'html', 'htm'], true)
            ? ('documents' . DIRECTORY_SEPARATOR . 'doctemplates')
            : ('documents' . DIRECTORY_SEPARATOR . 'clinic_templates');

        $destDir = $siteDir . DIRECTORY_SEPARATOR . $subDir;
        if (!is_dir($destDir) && !@mkdir($destDir, 0755, true)) {
            return ['success' => false, 'error' => 'Failed to create template directory.'];
        }

        $safeBase = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string)$file['name']));
        $destFileName = date('YmdHis') . '_' . $safeBase;
        $destPath = $destDir . DIRECTORY_SEPARATOR . $destFileName;

        if (!@move_uploaded_file($file['tmp_name'], $destPath) && !@copy($file['tmp_name'], $destPath)) {
            return ['success' => false, 'error' => 'Failed to save uploaded template file.'];
        }

        $relPath = str_replace(DIRECTORY_SEPARATOR, '/', $subDir . DIRECTORY_SEPARATOR . $destFileName);
        $id = sqlInsert(
            "INSERT INTO `mod_clinic_template` (`site_id`, `template_type`, `template_name`, `file_name`, `file_path`, `mime_type`, `uploaded_by`)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$siteId, $tplType, $tplName, $safeBase, $relPath, (string)($file['type'] ?? ''), $userId]
        );

        return ['success' => true, 'id' => $id, 'message' => "Template '$tplName' uploaded successfully."];
    }

    public static function deleteTemplate(int $id): array
    {
        self::ensureSchema();
        $siteId = self::getSiteId();
        $row = sqlQuery("SELECT * FROM `mod_clinic_template` WHERE `id` = ? AND `site_id` = ? LIMIT 1", [$id, $siteId]);
        if (!$row) {
            return ['success' => false, 'error' => 'Template not found.'];
        }

        $fullPath = self::getSiteDir() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $row['file_path']);
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }

        sqlStatement("DELETE FROM `mod_clinic_template` WHERE `id` = ? AND `site_id` = ?", [$id, $siteId]);
        return ['success' => true, 'message' => 'Template deleted.'];
    }
}
