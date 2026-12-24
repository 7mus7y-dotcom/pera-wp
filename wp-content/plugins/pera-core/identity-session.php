<?php
namespace Pera\Core;

defined('ABSPATH') || exit;

/** The Core gate remains in force if the optional Identity plugin is deactivated. */
final class IdentitySession
{
    private static array $scopes = [];
    private static array $tokens = [];

    public static function capture(array $cookie, $user): void
    {
        if (empty($cookie['token']) || !$user instanceof \WP_User) return;
        $session = \WP_Session_Tokens::get_instance($user->ID)->get($cookie['token']);
        if (isset($session['pera_identity'])) {
            self::$tokens[$user->ID] = $cookie['token'];
            self::$scopes[$user->ID] = $session['pera_identity'];
        }
    }

    public static function validate($id)
    {
        if (!$id || !isset(self::$scopes[$id])) return $id;
        $binding = self::$scopes[$id];
        if (!is_array($binding) || !class_exists(\Pera\Identity\Bridge::class)
            || !\Pera\Identity\Bridge::validSession((int)$id, $binding)) {
            \WP_Session_Tokens::get_instance($id)->destroy(self::$tokens[$id]);
            return 0;
        }
        return $id;
    }

    public static function restrict(int $id, array $record): array
    {
        if (!isset(self::$scopes[$id])) return $record;
        $app = self::$scopes[$id]['app'] ?? '';
        if (!in_array($app, ['crm','website'], true)) return [];
        $record['rules'] = array_filter($record['rules'] ?? [], static fn($key) =>
            $key === $app || str_starts_with($key, $app.'.'), ARRAY_FILTER_USE_KEY);
        return $record;
    }
}
