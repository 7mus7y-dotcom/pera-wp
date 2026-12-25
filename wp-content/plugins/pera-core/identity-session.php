<?php
namespace Pera\Core;

defined('ABSPATH') || exit;

/** The Core gate remains in force if the optional Identity plugin is deactivated. */
final class IdentitySession
{
    private static array $scopes = [];
    private static array $tokens = [];

    private static array $levels = [];

    public static function verified(int $id, string $app, string $level): void
    {
        self::$levels[$id] = [$app,$level];
    }

    public static function website(int $id): ?string
    {
        $level = self::$levels[$id] ?? [];
        return ($level[0] ?? '')==='website' ? $level[1] : null;
    }

    private static function managedRules(string $app,string $level): array
    {
        if ($app==='crm') {
            $rules=['clients'=>['view','create','edit'],'tasks'=>['view','create','edit'],
                'appointments'=>['view','create','edit'],'pipeline'=>['view','edit']];
            if (in_array($level,['team','manage'],true)) {
                $rules['clients'][]='reassign';
                $rules['performance']=['view'];
            }
            if ($level==='manage') {
                $rules['clients'][]='export';
                $rules['logs']=['view'];
            }
        } else {
            $edit=['view','edit'];
            if (in_array($level,['publish','manage'],true)) $edit[]='publish';
            $rules=['properties'=>$edit,'articles'=>$edit,'media'=>['view','upload']];
        }
        $out=[$app=>true];
        foreach ($rules as $module=>$actions) {
            $out["$app.$module"]=true;
            foreach ($actions as $action) $out["$app.$module.$action"]=true;
        }
        return $out;
    }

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
        if (!$id) return $id;
        if (!isset(self::$scopes[$id])) return get_user_meta($id,'_pera_identity_only',true) ? 0 : $id;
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
        if (isset(self::$levels[$id])) {
            $record['rules'] = self::managedRules(...self::$levels[$id]);
            return $record;
        }
        if (get_user_meta($id,'_pera_identity_only',true)) return [];
        if (!isset(self::$scopes[$id])) return $record;
        $app = self::$scopes[$id]['app'] ?? '';
        if (!in_array($app, ['crm','website'], true)) return [];
        $record['rules'] = array_filter($record['rules'] ?? [], static fn($key) =>
            $key === $app || str_starts_with($key, $app.'.'), ARRAY_FILTER_USE_KEY);
        return $record;
    }
}
