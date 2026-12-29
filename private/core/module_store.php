<?php

if (!function_exists('module_install_folder_name')) {
    function module_install_folder_name(string $manifestName): string {
        return preg_replace('/[^a-zA-Z0-9]/', '', $manifestName);
    }
}

if (!function_exists('read_module_manifest')) {
    function read_module_manifest(string $folderPath): ?array {
        $manifestPath = $folderPath . '/module.json';
        if (!is_file($manifestPath)) return null;
        $data = json_decode((string) file_get_contents($manifestPath), true);
        return is_array($data) ? $data : null;
    }
}

if (!function_exists('list_catalog_modules')) {
    function list_catalog_modules(): array {
        if (!defined('MODULE_STORE_PATH') || !is_dir(MODULE_STORE_PATH)) return [];

        $installedKeys = [];
        if (defined('MODULES_PATH') && is_dir(MODULES_PATH)) {
            foreach (scandir(MODULES_PATH) as $d) {
                if ($d === '.' || $d === '..') continue;
                $full = MODULES_PATH . '/' . $d;
                if (!is_dir($full)) continue;
                $installedKeys[$d] = true;
                $man = read_module_manifest($full);
                if ($man && isset($man['name'])) {
                    $installedKeys[module_install_folder_name($man['name'])] = true;
                    $installedKeys[strtolower((string) $man['name'])] = true;
                }
            }
        }

        $all = [];
        foreach (scandir(MODULE_STORE_PATH) as $d) {
            if ($d === '.' || $d === '..' || $d[0] === '.') continue;
            $full = MODULE_STORE_PATH . '/' . $d;
            if (!is_dir($full)) continue;
            $man = read_module_manifest($full);
            if (!$man || !isset($man['name'])) continue;
            $installName = module_install_folder_name((string) $man['name']);
            if ($installName === '') continue;
            $isInstalled = isset($installedKeys[$installName])
                || isset($installedKeys[$d])
                || isset($installedKeys[strtolower((string) $man['name'])]);
            $all[] = [
                'folder'       => $d,
                'name'         => (string) $man['name'],
                'version'      => $man['version'] ?? 'N/A',
                'description'  => $man['description'] ?? 'No description provided.',
                'install_name' => $installName,
                'installed'    => $isInstalled,
            ];
        }
        usort($all, static fn($a, $b) => strcasecmp($a['name'], $b['name']));
        return $all;
    }
}

if (!function_exists('list_store_modules')) {
    function list_store_modules(): array {
        return array_values(array_filter(
            list_catalog_modules(),
            static fn($m) => !$m['installed']
        ));
    }
}

if (!function_exists('install_store_module')) {
    function install_store_module(string $catalogFolder): array {
        if (!defined('MODULE_STORE_PATH') || !is_dir(MODULE_STORE_PATH)) {
            return ['ok' => false, 'message' => 'Store catalog is not configured.'];
        }
        if (!defined('MODULES_PATH') || !is_dir(MODULES_PATH)) {
            return ['ok' => false, 'message' => 'Modules directory is not configured.'];
        }
        $catalogFolder = basename($catalogFolder);
        if ($catalogFolder === '' || $catalogFolder === '.' || $catalogFolder === '..') {
            return ['ok' => false, 'message' => 'Invalid module path.'];
        }
        $src = MODULE_STORE_PATH . '/' . $catalogFolder;
        if (!is_dir($src)) {
            return ['ok' => false, 'message' => "Module '$catalogFolder' not found in the store catalog."];
        }
        $man = read_module_manifest($src);
        if (!$man || !isset($man['name'])) {
            return ['ok' => false, 'message' => "Module '$catalogFolder' has no valid module.json. Cannot install."];
        }
        $installName = module_install_folder_name((string) $man['name']);
        if ($installName === '') {
            return ['ok' => false, 'message' => "Module '$catalogFolder' has an invalid name in module.json."];
        }
        $dest = MODULES_PATH . '/' . $installName;
        if (is_dir($dest)) {
            return ['ok' => false, 'message' => "A folder named '$installName' already exists in /modules. Cannot install duplicate."];
        }
        if (!module_store_rcopy($src, $dest)) {
            return ['ok' => false, 'message' => "Failed to copy '$catalogFolder' into '/modules/$installName'. Installation aborted."];
        }
        return ['ok' => true, 'message' => "Module '$installName' installed from the store. You may now activate it."];
    }
}

if (!function_exists('module_store_rcopy')) {
    function module_store_rcopy(string $src, string $dst): bool {
        if (!is_dir($src)) return false;
        if (!is_dir($dst) && !@mkdir($dst, 0777, true)) return false;
        foreach (scandir($src) as $f) {
            if ($f === '.' || $f === '..') continue;
            $s = $src . '/' . $f;
            $d = $dst . '/' . $f;
            if (is_link($s)) {
                $target = readlink($s);
                if ($target !== false && is_dir($target)) {
                    if (!module_store_rcopy($target, $d)) return false;
                } elseif (is_file($s)) {
                    if (!@copy($s, $d)) return false;
                }
            } elseif (is_dir($s)) {
                if (!module_store_rcopy($s, $d)) return false;
            } else {
                if (!@copy($s, $d)) return false;
            }
        }
        return true;
    }
}