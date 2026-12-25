<?php
namespace Pera\Core;

defined('ABSPATH') || exit;

/** Application grants are limited to dedicated staff; legacy enrollment is explicit. */
final class Staff
{
    public const ROLE = 'pera_core_staff';
    private const CRM = ['edit_crm_clients', 'edit_crm_deals', 'edit_crm_leads', 'read_crm_client',
        'edit_crm_client', 'read_private_crm_clients'];

    public static function register(): void
    {
        if (!get_role(self::ROLE)) add_role(self::ROLE, 'Pera staff', ['read' => true]);
    }

    public static function managed($user): bool
    {
        return $user instanceof \WP_User && array_values($user->roles) === [self::ROLE];
    }

    private static function key(): string
    {
        return '_pera_staff_v1_' . get_current_blog_id();
    }

    public static function record(int $id): array
    {
        $record = get_user_meta($id, self::key(), true);
        return is_array($record) ? $record : [];
    }

    public static function effective(int $id): array
    {
        $record = self::record($id);
        return class_exists(IdentitySession::class) ? IdentitySession::restrict($id, $record) : $record;
    }

    public static function authenticate($user)
    {
        if ($user instanceof \WP_User && get_user_meta($user->ID,'_pera_identity_only',true)) {
            return new \WP_Error('identity_required','Use Pera Identity to sign in.');
        }
        if (!is_multisite() && self::managed($user) && empty(self::record($user->ID)['active'])) {
            return new \WP_Error('staff_inactive','Sign-in unavailable. Contact your administrator.');
        }
        return $user;
    }

    public static function login($name, $user): void
    {
        if (self::managed($user)) update_user_meta($user->ID,'_pera_login_'.get_current_blog_id(),time());
    }

    public static function caps($caps, $required, $args, $user)
    {
        if (!self::managed($user) || !empty($caps['manage_options'])) return $caps;
        if (method_exists($user, 'get_site_id') && (int) $user->get_site_id() !== (int) get_current_blog_id()) return $caps;
        $r = self::effective($user->ID);
        if (($r['active'] ?? false) !== true) return $caps;
        $web = class_exists(IdentitySession::class) ? IdentitySession::website($user->ID) : null;
        if ($web) {
            $caps['pera_identity_editorial_admin']=true;
            $caps['edit_posts']=$caps['upload_files']=true;
            if ($web!=='edit') $caps['publish_posts']=$caps['edit_published_posts']=true;
            if ($web==='manage') {
                foreach (['edit_others_posts','edit_pages','edit_others_pages','edit_published_pages','publish_pages','manage_categories'] as $cap) $caps[$cap]=true;
            }
        }
        if (Policy::allows($r, 'crm.clients.view')) {
            foreach (self::CRM as $key) $caps[$key] = true;
        }
        if (Policy::allows($r,'portal.inventory.view')) $caps['access_pera_portal'] = true;
        foreach ([
            'crm.clients.reassign'=>'peracrm_manage_assignments',
            'crm.performance.view'=>'view_crm_reports',
            'crm.logs.view'=>'pera_staff_view_logs',
            'portal.desk.view'=>'pera_staff_sales_desk',
            'portal.quotes.create'=>'pera_portal_create_quotes',
            'portal.quotes.revoke'=>'pera_portal_revoke_quotes',
            'portal.inventory.edit'=>'pera_portal_manage_inventory',
            'portal.payment_plans.edit'=>'pera_portal_manage_payment_plans',
            'website'=>'pera_access_manage_dashboard',
        ] as $key=>$cap) {
            if (Policy::allows($r, $key)) $caps[$cap] = true;
        }
        return $caps;
    }

    public static function redirect($redirect, $requested, $user)
    {
        if (!$user instanceof \WP_User) return $redirect;
        if (self::managed($user) || ($requested === home_url('/workspace/') && Workspace::apps($user))) {
            return Workspace::target($user,$requested);
        }
        return $redirect;
    }

    private static function fail(string $message, int $code = 400): void
    {
        wp_die(esc_html($message), '', ['response' => $code, 'back_link' => true]);
    }

    /** Query only known staff roles, never the public client/lead directory. */
    public static function directoryRoles(): array
    {
        return [self::ROLE, 'administrator', 'employee', 'manager', 'advisor',
            'pera_portal_employee', 'pera_portal_manager', 'pera_portal_admin',
            'pera_portal_calls', 'pera_portal_reception', 'pera_portal_agent', 'pera_portal_investor'];
    }

    private static function targetAllowed($user): bool
    {
        return $user instanceof \WP_User && $user->ID !== get_current_user_id()
            && !(is_multisite() && is_super_admin($user->ID))
            && !user_can($user, 'manage_options') && current_user_can('edit_user', $user->ID)
            && current_user_can('promote_user', $user->ID);
    }

    public static function editable($user): bool
    {
        return self::managed($user) && self::targetAllowed($user)
            && !array_diff(array_keys((array) $user->caps), [self::ROLE]);
    }

    /** Explicit replacement only. Mixed roles, custom grants, special-purpose roles and
     * network identities require separate review; never convert on login or discovery. */
    public static function enrollable($user): bool
    {
        if (is_multisite() || !self::targetAllowed($user) || count($user->roles) !== 1) return false;
        $role = reset($user->roles);
        return in_array($role, ['employee', 'manager', 'pera_portal_employee',
            'pera_portal_manager', 'pera_portal_admin'], true)
            && !array_diff(array_keys((array) $user->caps), [$role]) && !self::record($user->ID);
    }

    public static function directoryStatus($user): string
    {
        if (self::managed($user)) {
            if (!self::editable($user)) return 'protected';
            return !empty(self::record($user->ID)['active']) ? 'active' : 'paused';
        }
        return self::enrollable($user) ? 'legacy' : 'protected';
    }

    private static function cleanName($value): string
    {
        return is_string($value) ? trim(sanitize_text_field($value)) : '';
    }

    public static function submit(string $url): void
    {
        if (!current_user_can('manage_options') || !current_user_can('pera_access_manage_dashboard')
            || !current_user_can('promote_users')) self::fail('Administrator access required.', 403);
        check_admin_referer('pera_staff');
        $data = wp_unslash($_POST);
        $op = $data['staff_action'] ?? '';
        $creating = $op === 'create';
        $enrolling = $op === 'enroll';
        $old = [];
        if (!$creating) {
            $id = filter_var($data['staff_id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $user = $id ? get_userdata($id) : false;
            if ($enrolling ? !self::enrollable($user) : !self::editable($user)) self::fail('Select an eligible staff account.', 403);
            $old = self::record($id);
            if (($data['revision'] ?? '') !== AccessPlans::revision($old)) self::fail('Reload the changed account.', 409);
        }
        if ($op === 'profile') {
            if (is_multisite() && !is_super_admin()) self::fail('Network administrator required to edit a shared identity.', 403);
            $name = self::cleanName($data['person'] ?? null);
            if ($name === '' || strlen($name) > 250) self::fail('Enter a valid display name.');
            // Identity/email changes are deliberately separate from application permission changes.
            $result = wp_update_user(['ID'=>$id, 'display_name'=>$name]);
            if (is_wp_error($result)) self::fail('Could not update staff profile.');
            wp_safe_redirect(add_query_arg(['staff_result'=>'profile'], $url), 303);
            exit;
        }
        if ($op==='logout') {
            if (is_multisite() && !is_super_admin()) self::fail('Network administrator required.',403);
            \WP_Session_Tokens::get_instance($id)->destroy_all();
            $next = $old;
        } elseif ($op === 'invite') {
            if (is_multisite() && !is_super_admin()) self::fail('Network administrator required to reset a shared account.', 403);
            if (empty($old['active']) || ($data['confirm'] ?? '') !== 'yes') self::fail('Confirm the invitation first.');
            $result = retrieve_password($user->user_login);
            if ($result !== true) self::fail('WordPress could not send the setup link. Check email delivery.', 502);
            $next = $old;
            $next['invited'] = time();
        } elseif ($op === 'pause') {
            $next = $old;
            $next['active'] = false;
        } elseif ($creating || $enrolling || $op === 'update') {
            $rules = AccessPlans::normalize(is_array($data['keys'] ?? null) ? $data['keys'] : []);
            if (!$rules || empty($data['complete'])) self::fail('Choose at least one action and submit the complete form.');
            $crm = isset($rules['crm']);
            $portal = isset($rules['portal']);
            if ($crm && !isset($rules['crm.clients.view'])) self::fail('CRM requires Clients → View.');
            if ($portal && !isset($rules['portal.inventory.view'])) self::fail('Portal requires Inventory → View.');
            foreach (AccessPlans::permissions()->catalog() as $app=>$modules) {
                foreach ($modules as $module=>$actions) {
                    $key = "$app.$module";
                    if (isset($rules[$key]) && in_array('view',$actions,true) && !isset($rules["$key.view"])) {
                        self::fail("Enable View for $key.");
                    }
                }
            }
            foreach (['properties','articles'] as $group) {
                if (isset($rules["website.$group.publish"]) && !isset($rules["website.$group.edit"])) self::fail('Publishing requires editing permission.');
            }
            if (isset($rules['crm.clients.export']) && !isset($rules['crm.pipeline.view'])) self::fail('CSV exports require pipeline view.');
            if (isset($rules['portal.payment_plans.edit']) && !isset($rules['portal.inventory.edit'])) self::fail('Payment plan editing requires inventory editing.');
            if (isset($rules['portal.reports.view']) && !isset($rules['portal.desk.view'])) self::fail('Portal reports require Sales desk view.');
            $buildings = 'all';
            if ($portal && ($data['scope'] ?? '') !== 'all') {
                $buildings = [];
                foreach ((array)($data['buildings'] ?? []) as $b) {
                    if (!is_numeric($b) || get_post_type((int)$b) !== 'pera_building' || get_post_status((int)$b) !== 'publish') self::fail('Invalid building.');
                    $buildings[] = (int)$b;
                }
                if (!$buildings) self::fail('Choose at least one building or select all buildings.');
                foreach (['desk','reports','inventory.edit','payment_plans','presentation','quotes.revoke'] as $k) {
                    if (isset($rules['portal.'.$k])) self::fail('Selected buildings allow inventory viewing, quote creation and reservations only. Remove office-wide permissions.');
                }
            }
            if ($crm && !function_exists('peracrm_user_can_access_crm')) self::fail('Activate CRM first.');
            if ($portal && !function_exists('pera_portal_user_can_access')) self::fail('Activate Portal first.');
            if (function_exists('pera_portal_user_can_access') && !function_exists('pera_portal_explicit_staff')) {
                self::fail('Update Portal before activating staff access.');
            }
            if (($data['confirm'] ?? '') !== 'yes') self::fail('Confirm the application permissions.');
            $next = ['active'=>true, 'rules'=>$rules, 'buildings'=>$buildings, 'invited'=>$old['invited'] ?? 0];
            if ($creating || $enrolling) {
                $role = get_role(self::ROLE);
                if (!$role || array_diff(array_keys(array_filter($role->capabilities)), ['read'])) self::fail('Check the Pera staff role.', 409);
            }
            if ($enrolling) {
                if (($data['replace_legacy'] ?? '') !== 'yes') self::fail('Confirm replacement of the existing role.');
                $next['previous_role'] = reset($user->roles);
            } elseif (!empty($old['previous_role'])) {
                $next['previous_role'] = $old['previous_role'];
            }
            if ($creating) {
                if (!current_user_can('create_users') || is_multisite()) self::fail('Create a site staff account in WordPress first.', 403);
                $email = is_string($data['email'] ?? null) ? trim($data['email']) : '';
                $name = self::cleanName($data['person'] ?? null);
                if (!$name || strlen($name) > 250 || !is_email($email) || email_exists($email) || username_exists($email)) {
                    self::fail('Enter a name and an unused email address.');
                }
                $id = wp_insert_user(['user_login'=>'staff-' . wp_generate_uuid4(), 'user_email'=>$email,
                    'display_name'=>$name, 'user_pass'=>wp_generate_password(48), 'role'=>self::ROLE]);
                if (is_wp_error($id)) self::fail('Could not create staff account.');
                if (!self::editable(get_userdata($id))) self::fail('Account created without application grants. Check its role.', 409);
            }
        } else {
            self::fail('Invalid staff action.');
        }
        $next['by'] = get_current_user_id();
        $next['history'] = array_slice(array_merge($old['history'] ?? [], [[
            'time'=>time(), 'action'=>$op, 'actor'=>$next['by'],
            'added'=>array_keys(array_diff_key($next['rules'] ?? [],$old['rules'] ?? [])),
            'removed'=>array_keys(array_diff_key($old['rules'] ?? [],$next['rules'] ?? [])),
            'scope'=>$next['buildings'] ?? [],
        ]]),-30);
        $next['version'] = wp_generate_uuid4();
        // Recheck the identity before persisting a proposed conversion. The original
        // role remains in place until the permission record is written successfully.
        if ($enrolling) {
            $user = get_userdata($id);
            if (!self::enrollable($user) || reset($user->roles) !== $next['previous_role']) {
                self::fail('The existing account changed. Reload before retrying.', 409);
            }
        }
        $written = $old ? update_user_meta($id, self::key(), $next, $old) : add_user_meta($id, self::key(), $next, true);
        if (!$written) self::fail('The account changed or could not be saved. Reload before retrying.', 409);
        if ($enrolling) {
            // Re-read before changing roles. If a concurrent edit is detected, remove
            // only our exact proposed record, leaving the other account changes alone.
            $user = get_userdata($id);
            if (!self::targetAllowed($user) || $user->roles !== [$next['previous_role']]
                || array_diff(array_keys((array) $user->caps), [$next['previous_role']])) {
                delete_user_meta($id, self::key(), $next);
                self::fail('The existing account changed. Review it before retrying.', 409);
            }
            $user->set_role(self::ROLE);
            if (!self::editable(get_userdata($id)) || self::record($id) !== $next) {
                delete_user_meta($id, self::key(), $next);
                self::fail('Role replacement could not be verified. Review the account in WordPress before retrying.', 409);
            }
            \WP_Session_Tokens::get_instance($id)->destroy_all();
        }
        if ($op === 'pause' && (!is_multisite() || is_super_admin())) \WP_Session_Tokens::get_instance($id)->destroy_all();
        wp_safe_redirect(add_query_arg(['staff_result'=>$op], $url), 303);
        exit;
    }
}
