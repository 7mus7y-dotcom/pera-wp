<?php
namespace Pera\Identity;

use Pera\Identity\Vendor\JWT\{JWT,JWK};

defined('ABSPATH') || exit;

final class Provider
{
    public static function config(string $app): ?array
    {
        if (!defined('PERA_IDENTITY_ENABLED')) return Connections::config($app);
        if (!in_array($app,['crm','website'],true) || !defined('PERA_IDENTITY_ENABLED')
            || PERA_IDENTITY_ENABLED !== true || !defined('PERA_IDENTITY_ISSUER') || is_multisite()
            || !class_exists(\Pera\Core\IdentitySession::class)) return null;
        $prefix = 'PERA_IDENTITY_'.strtoupper($app);
        if (!defined($prefix.'_ID') || !defined($prefix.'_SECRET')) return null;
        $id = constant($prefix.'_ID');
        $secret = constant($prefix.'_SECRET');
        $issuer = PERA_IDENTITY_ISSUER;
        $site = untrailingslashit(home_url('/'));
        foreach ([$site,$issuer] as $origin) {
            if (!is_string($origin) || !preg_match('~\Ahttps://[a-zA-Z0-9.-]+(?::[0-9]{1,5})?\z~',$origin)
                || !filter_var($origin,FILTER_VALIDATE_URL)) return null;
        }
        if (!is_string($id) || !$id || !is_string($secret) || !$secret || $issuer === $site) return null;
        $callback = $site.'/staff-identity/'.$app.'/callback';

        return compact('id','secret','issuer','callback','app');
    }

    private static function json(string $url, array $form = [], ?string $handle = null): array
    {
        $args = ['timeout'=>6,'redirection'=>0,'limit_response_size'=>65536,
            'headers'=>['Accept'=>'application/json'],'sslverify'=>true];
        if ($handle !== null) $args['headers']['Authorization'] = 'Bearer '.$handle;
        $response = $form ? wp_safe_remote_post($url,$args+['body'=>$form]) : wp_safe_remote_get($url,$args);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            throw new \RuntimeException('Identity unavailable');
        }

        return json_decode(wp_remote_retrieve_body($response),true,32,JSON_THROW_ON_ERROR);
    }

    public static function subject(array $config, array $pending, string $code): array
    {
        $issuer = $config['issuer'];
        $metadata = self::json($issuer.'/.well-known/openid-configuration');
        foreach (['issuer'=>'','authorization_endpoint'=>'/oauth/authorize','token_endpoint'=>'/oauth/token','jwks_uri'=>'/oauth/jwks'] as $key=>$path) {
            if (($metadata[$key] ?? null) !== $issuer.$path) throw new \RuntimeException('Issuer mismatch');
        }
        $result = self::json($issuer.'/oauth/token',[
            'grant_type'=>'authorization_code','client_id'=>$config['id'],'client_secret'=>$config['secret'],
            'code'=>$code,'code_verifier'=>$pending['verifier'],'redirect_uri'=>$config['callback'],
        ]);
        if (($result['pera_application'] ?? null) !== $config['app'] || !is_string($result['id_token'] ?? null)
            || strlen($result['id_token']) > 16384) throw new \RuntimeException('Wrong application');
        foreach (['JWTExceptionWithPayloadInterface','BeforeValidException','ExpiredException',
                  'SignatureInvalidException','Key','JWT','JWK'] as $file) {
            require_once __DIR__.'/vendor/php-jwt/src/'.$file.'.php';
        }
        $jwks = self::json($issuer.'/oauth/jwks');
        $keys = array_values(array_filter($jwks['keys'] ?? [], static fn($key) =>
            ($key['kty'] ?? '') === 'RSA' && ($key['alg'] ?? '') === 'RS256'
            && ($key['use'] ?? '') === 'sig' && !empty($key['kid'])));
        $claims = JWT::decode($result['id_token'], JWK::parseKeySet(['keys'=>$keys]));
        $id = $config['id'];
        if (($claims->iss ?? null) !== $issuer || !in_array($claims->aud ?? null,[$id,[$id]],true)
            || (isset($claims->azp) && $claims->azp !== $id) || ($claims->nonce ?? null) !== $pending['nonce']
            || !is_int($claims->iat ?? null) || !is_int($claims->exp ?? null)
            || $claims->iat < $pending['issued']-60 || $claims->iat > time()+60 || $claims->exp <= time()
            || $claims->exp <= $claims->iat || $claims->exp > $claims->iat+3660
            || !is_string($claims->sub ?? null) || !preg_match('/^[1-9][0-9]{0,19}$/D',$claims->sub)) {
            throw new \RuntimeException('Invalid identity');
        }
        $handle = $result['pera_session'] ?? null;
        if (!is_string($handle) || !preg_match('/^[a-f0-9]{64}$/D',$handle)) {
            throw new \RuntimeException('Missing Identity session');
        }
        return [$claims->sub, $handle, $result['pera_staff'] ?? null];
    }

    public static function status(array $config, $handle): ?array
    {
        if (!is_string($handle) || !preg_match('/^[a-f0-9]{64}$/D',$handle)) return null;
        try {
            $data = self::json($config['issuer'].'/oauth/session-status',['client_id'=>$config['id']],$handle);
            if (($data['active'] ?? null) === true && ($data['pera_application'] ?? null) === $config['app']
                && is_string($data['sub'] ?? null) && preg_match('/^[1-9][0-9]{0,19}$/D',$data['sub'])) {
                return $data;
            }
        } catch (\Throwable) {
            // Deny this federated session if Identity cannot confirm access.
        }
        return null;
    }
}
