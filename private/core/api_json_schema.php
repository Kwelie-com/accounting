<?php
if (!function_exists('api_json_schema_validate')) {
    function api_json_schema_validate($value, array $schema): array {
        $errors = [];
        api_json_schema_check('', $value, $schema, $errors);
        return ['ok' => empty($errors), 'errors' => $errors];
    }

    function api_json_schema_check(string $path, $value, array $schema, array &$errors): void {
        if (!isset($schema['type'])) {
            return;
        }
        $type = $schema['type'];

        $typeOk = false;
        switch ($type) {
            case 'object':
                $typeOk = is_array($value) && ($value === [] || !array_is_list($value));
                break;
            case 'array':
                $typeOk = is_array($value) && array_is_list($value);
                break;
            case 'string':
                $typeOk = is_string($value);
                break;
            case 'integer':
                $typeOk = is_int($value);
                break;
            case 'number':
                $typeOk = is_int($value) || is_float($value);
                break;
            case 'boolean':
                $typeOk = is_bool($value);
                break;
            case 'null':
                $typeOk = $value === null;
                break;
            default:
                $typeOk = true;
        }
        if (!$typeOk) {
            $errors[] = ($path === '' ? '<root>' : $path) . ': expected type ' . $type;
            return;
        }

        if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) {
            $errors[] = ($path === '' ? '<root>' : $path) . ': value not in enum [' . implode(', ', array_map('json_encode', $schema['enum'])) . ']';
            return;
        }

        if ($type === 'object' && is_array($value)) {
            $props = $schema['properties'] ?? [];
            $required = $schema['required'] ?? [];
            foreach ($required as $r) {
                if (!array_key_exists($r, $value)) {
                    $errors[] = ($path === '' ? '' : $path . '.') . $r . ': required';
                }
            }
            $additional = array_key_exists('additionalProperties', $schema) ? $schema['additionalProperties'] : false;
            foreach ($value as $k => $v) {
                $childPath = ($path === '' ? '' : $path . '.') . $k;
                if (isset($props[$k])) {
                    api_json_schema_check($childPath, $v, $props[$k], $errors);
                } elseif ($additional === false) {
                    $errors[] = $childPath . ': additional property not allowed';
                } elseif (is_array($additional)) {
                    api_json_schema_check($childPath, $v, $additional, $errors);
                }
            }
        }

        if ($type === 'array' && is_array($value)) {
            $minItems = $schema['minItems'] ?? 0;
            if (count($value) < $minItems) {
                $errors[] = ($path === '' ? '<root>' : $path) . ': expected at least ' . $minItems . ' item(s)';
            }
            $items = $schema['items'] ?? null;
            if ($items !== null) {
                foreach ($value as $i => $v) {
                    api_json_schema_check($path . '[' . $i . ']', $v, $items, $errors);
                }
            }
        }
    }
}