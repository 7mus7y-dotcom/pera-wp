<?php
namespace Pera\Identity;

use Pera\Core\Staff;

defined('ABSPATH') || exit;

/** Optional Pera-only onboarding. Classic installations keep their existing configuration. */
final class Connections
{
    private const ISSUER = 'https://account.peraproperty.com';
    private const SITE = 'https://www.peraproperty.com';

    public static function menu(): void
    {
        add_options_page('Pera Identity','Pera Identity','manage_options','pera-identity',[self::class,'page']);
    }

    private static function key(): string
    {
        return hash_hmac('sha256','pera-identity-pair-v1',wp_salt('auth'),true);
    }

    public static function config(string $app): ?array
    {
        if (!in_array($app,['website','crm'],true) || is_multisite() || untrailingslashit(home_url('/'))!==self::SITE
            || !function_exists('sodium_crypto_secretbox_open') || !class_exists(Staff::class)) return null;
        $value = get_option('pera_pair_'.$app);
        if (!$value || !is_string($value)) return null;
        try {
            $bytes = base64_decode($value,true);
            $size = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
            $json = sodium_crypto_secretbox_open(substr($bytes,$size),substr($bytes,0,$size),self::key());
            if (!$json) return null;
            $data = json_decode($json,true,8,JSON_THROW_ON_ERROR);
            if (($data['app'] ?? '')!==$app) return null;
            return ['app'=>$app,'issuer'=>self::ISSUER,'callback'=>self::SITE.'/staff-identity/'.$app.'/callback',
                'id'=>$data['client_id'],'secret'=>$data['client_secret'],'managed'=>true];
        } catch (\Throwable) {
            return null;
        }
    }

    private static function pair(string $app,string $code): bool
    {
        if (!in_array($app,['website','crm'],true) || !preg_match('/^[a-f0-9]{48}$/D',$code)) return false;
        $response = wp_safe_remote_post(self::ISSUER.'/oauth/pair',[
            'redirection'=>0,'timeout'=>8,'sslverify'=>true,'limit_response_size'=>4096,
            'headers'=>['Authorization'=>'Bearer '.$code,'Accept'=>'application/json'],
            'body'=>['app'=>$app,'callback'=>self::SITE.'/staff-identity/'.$app.'/callback'],
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response)!==200) return false;
        $data = json_decode(wp_remote_retrieve_body($response),true);
        if (($data['app'] ?? '')!==$app || !is_string($data['client_id'] ?? null) || !wp_is_uuid($data['client_id'])
            || !is_string($data['client_secret'] ?? null) || strlen($data['client_secret'])<32) return false;
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return update_option('pera_pair_'.$app,base64_encode($nonce.sodium_crypto_secretbox(wp_json_encode($data),$nonce,self::key())),false);
    }

    public static function page(): void
    {
        if (!current_user_can('manage_options') || !is_ssl() || is_multisite()) wp_die('Site administrator required.');
        if (untrailingslashit(home_url('/'))!==self::SITE || defined('PERA_IDENTITY_ENABLED')
            || !class_exists(Staff::class) || !function_exists('sodium_crypto_secretbox')) {
            echo '<p>Browser pairing needs the Pera website, Pera Core, Sodium and no legacy Identity configuration constant.</p>';
            return;
        }
        echo '<div class="wrap"><h1>Pera Identity</h1>';
        if (($_SERVER['REQUEST_METHOD'] ?? '')==='POST') {
            check_admin_referer('pera_pair');
            $ok = false;
            if (isset($_POST['pairing']) && is_string($_POST['pairing'])) {
                $ok = self::pair(sanitize_key($_POST['app'] ?? ''),trim(wp_unslash($_POST['pairing'])));
            } elseif (isset($_POST['confirm']) && current_user_can('promote_users') &&
                (self::config('crm') || self::config('website'))) {
                $owner = ($_POST['confirm'] ?? '') === 'owner';
                $ok = Bridge::approve($owner ? get_current_user_id() : absint($_POST['staff'] ?? 0),
                    sanitize_text_field(wp_unslash($_POST['subject'] ?? '')),self::ISSUER,
                    is_string($_POST['local_password'] ?? null) ? wp_unslash($_POST['local_password']) : '',$owner);
            }
            echo $ok ? (isset($_POST['confirm']) ? '<p>Approved for 10 minutes. Sign out of WordPress and open CRM or Website from the matching Identity account.</p>' : '<p>Saved. Confirm access from Identity.</p>') : '<p>Unable to save. Check the connection or account details.</p>';
        }
        foreach (['crm'=>'CRM','website'=>'Website · WP Admin'] as $app=>$name) {
            echo '<h2>'.esc_html($name).' · '.(self::config($app) ? 'Paired' : 'Not paired').'</h2><form method="post">';
            wp_nonce_field('pera_pair');
            echo '<input type="hidden" name="app" value="'.esc_attr($app).'"><label>Code from Identity → Connections <input type="password" autocomplete="off" name="pairing" required maxlength="48"></label> <button class="button">Pair</button></form>';
        }
        if (!self::config('crm') && !self::config('website')) return;
        foreach (['owner'=>'Link my administrator account','staff'=>'Link existing dedicated staff'] as $kind=>$title) {
            echo '<h2>'.esc_html($title).'</h2><form method="post">';
            wp_nonce_field('pera_pair');
            if ($kind==='owner') {
                echo '<p>Super Administrators only. Your independent WordPress login stays unchanged. A separate restricted staff profile handles CRM and editorial sessions. The verified Identity email must match your WordPress email.</p>';
            } else {
                echo '<p>Only active dedicated Pera staff are eligible. After the matching Identity sign-in, local sessions end and this account becomes Identity-only. Do not use this for public accounts or mixed roles.</p>';
                echo '<label>WP staff ID <input required type="number" min="1" name="staff"></label> ';
            }
            echo '<label>Identity subject from the staff card <input required name="subject" inputmode="numeric" pattern="[1-9][0-9]{0,19}"></label> ';
            echo '<label>Your current WordPress password <input type="password" name="local_password" autocomplete="current-password" required></label>';
            echo '<p><label><input type="checkbox" name="confirm" value="'.esc_attr($kind).'" required> I verified both records and approve this link</label></p>';
            echo '<button class="button">Approve for 10 minutes</button></form>';
        }
        echo '</div>';
    }
}
