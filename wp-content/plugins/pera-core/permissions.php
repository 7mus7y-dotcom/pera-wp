<?php
namespace Pera\Core;

defined('ABSPATH') || exit;

/**
 * Offline preview only. Each application supplies its own module => actions map.
 * Never consult WordPress roles or grant privileges as a side effect of registration.
 */
final class Permissions
{
    private array $apps = [];

    public function register(string $app, array $modules): void
    {
        if (isset($this->apps[$app]) || !$modules) {
            throw new \InvalidArgumentException('Duplicate or empty application');
        }
        self::checkKey($app);
        foreach ($modules as $module => $actions) {
            self::checkKey($module);
            if (!is_array($actions) || !$actions) {
                throw new \InvalidArgumentException('Missing module actions');
            }
            foreach ($actions as $action) {
                self::checkKey($action);
            }
        }
        $this->apps[$app] = $modules;
    }

    private static function checkKey($key): void
    {
        if (!is_string($key) || !preg_match('/^[a-z][a-z0-9_]*$/D', $key)) {
            throw new \InvalidArgumentException('Invalid permission key');
        }
    }

    public function catalog(): array
    {
        return $this->apps;
    }

    /** Rules use app, app.module and app.module.action keys with boolean values. */
    public function preview(array $template, array $overrides, string $app, string $module, string $action): bool
    {
        if (!in_array($action, $this->apps[$app][$module] ?? [], true)) {
            return false;
        }
        $rules = $overrides + $template;
        foreach ([$app, "$app.$module", "$app.$module.$action"] as $key) {
            if (($rules[$key] ?? false) !== true) {
                return false;
            }
        }
        return true;
    }
}
