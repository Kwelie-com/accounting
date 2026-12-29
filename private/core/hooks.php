<?php
class HookService {
    private $hooks = [];

    public function __construct(array $activeModulePaths) {
        foreach ($activeModulePaths as $modulePath) {
            $manifestPath = MODULES_PATH . $modulePath . '/module.json';
            if (file_exists($manifestPath)) {
                $manifest = json_decode(file_get_contents($manifestPath), true);
                if (isset($manifest['hooks']) && is_array($manifest['hooks'])) {
                    foreach ($manifest['hooks'] as $hook) {
                        if (isset($hook['hook_point']) && isset($hook['file'])) {
                            $this->register(
                                $hook['hook_point'],
                                $modulePath,
                                $hook['file'],
                                $hook['priority'] ?? 10
                            );
                        }
                    }
                }
            }
        }

        foreach ($this->hooks as &$point) {
            uasort($point, function ($a, $b) {
                return $a['priority'] <=> $b['priority'];
            });
        }
    }

    private function register(string $hookName, string $modulePath, string $file, int $priority): void {
        if (!isset($this->hooks[$hookName])) {
            $this->hooks[$hookName] = [];
        }
        $this->hooks[$hookName][] = [
            'module_path' => $modulePath,
            'file' => $file,
            'priority' => $priority
        ];
    }

    public function dispatch(string $hookName, array $context = []) {
        if (isset($this->hooks[$hookName])) {
            foreach ($this->hooks[$hookName] as $hook) {
                $fullPath = MODULES_PATH . $hook['module_path'] . '/' . $hook['file'];
                if (file_exists($fullPath)) {
                    try {
                        $result = include $fullPath;
                        if ($result !== null) {
                            return $result;
                        }
                    } catch (Throwable $e) {
                        error_log("Error in hook '{$hookName}' from module '{$hook['module_path']}': " . $e->getMessage());
                    }
                }
            }
        }
        return null;
    }

    public function dispatch_gather(string $hookName, array $initialContext = []): array
    {
        $context = $initialContext;
        if (isset($this->hooks[$hookName])) {
            foreach ($this->hooks[$hookName] as $hook) {
                $fullPath = MODULES_PATH . $hook['module_path'] . '/' . $hook['file'];
                if (file_exists($fullPath)) {
                    try {
                        include $fullPath;
                    } catch (Throwable $e) {
                        error_log("Error in gather hook '{$hookName}' from module '{$hook['module_path']}': " . $e->getMessage());
                    }
                }
            }
        }
        return $context;
    }
}
