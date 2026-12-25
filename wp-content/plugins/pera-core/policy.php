<?php
namespace Pera\Core;

defined('ABSPATH') || exit;

/** Decisions for dedicated staff only. Existing application checks still apply. */
final class Policy
{
    public static function current(): ?array
    {
        $user = wp_get_current_user();
        if (!Staff::managed($user) || (is_multisite() && is_super_admin($user->ID))) return null;
        $record = Staff::effective($user->ID);
        return ($record['active'] ?? false) === true ? $record : [];
    }

    public static function allows(array $record, string $key): bool
    {
        $rules = $record['rules'] ?? [];
        foreach (explode('.', $key) as $part) {
            $path = isset($path) ? "$path.$part" : $part;
            if (($rules[$path] ?? false) !== true) return false;
        }
        return true;
    }

    public static function permitted(string $key): bool
    {
        $r = self::current();
        return $r === null || self::allows($r, $key);
    }

    public static function deny(): void
    {
        wp_die('This staff account does not have access to that action.', 'Access denied', ['response'=>403, 'back_link'=>true]);
    }

    public static function crmPage(string $view, string $action): string
    {
        if ($action !== '') return $action === 'new' ? 'crm.clients.create' : '';
        return match ($view) {
            '', 'overview', 'leads', 'clients', 'client' => 'crm.clients.view',
            'tasks', 'appointments', 'pipeline', 'performance' => "crm.$view.view",
            'whatsapp_logs', 'email_logs' => 'crm.logs.view',
            default => '',
        };
    }

    public static function guardPages(): void
    {
        $r = self::current();
        if ($r === null) return;
        if (function_exists('pera_is_crm_route') && pera_is_crm_route()) {
            $view = sanitize_key((string)get_query_var('pera_crm_view'));
            $action = sanitize_key((string)get_query_var('pera_crm_action'));
            if (!self::allows($r, self::crmPage($view, $action))) self::deny();
            if ($view==='client' && isset($_POST['pera_crm_property_action']) && !self::allows($r,'crm.clients.edit')) self::deny();
            if (!$action && in_array($view, ['', 'overview'], true) && (!self::allows($r, 'crm.tasks.view') || !self::allows($r, 'crm.pipeline.view'))) {
                wp_safe_redirect(home_url('/crm/clients/'));
                exit;
            }
        }
        if (sanitize_key((string)get_query_var('pera_portal_page')) === 'building'
            && (!self::allows($r, 'portal.inventory.view') || !self::building($r, absint(get_query_var('pera_building_id'))))) self::deny();
    }

    public static function crmAction(string $action, array $data): string
    {
        if ($action === 'client_action') {
            return match ($data['form_type'] ?? '') {
                'profile','property-link','note','note-edit','note-delete'=>'clients.edit',
                'advisor'=>'clients.reassign', 'deal','status'=>'pipeline.edit',
                'reminder'=>'tasks.create', 'reminder-status'=>'tasks.edit', default=>'',
            };
        }
        if ($action === 'appointments') {
            $payload = is_string($data['payload'] ?? null) ? json_decode($data['payload'], true) : [];
            return match ($payload['operation'] ?? '') {
                'save' => (int)($payload['id'] ?? 0) > 0 ? 'appointments.edit' : 'appointments.create',
                'client','refresh','history','conflicts','search','get','list' => 'appointments.view',
                default => '',
            };
        }
        if ($action === 'pipeline_bulk_action') {
            return match ($data['bulk_action'] ?? '') {
                'move_stage'=>'pipeline.edit', 'reassign_advisor'=>'clients.reassign', 'add_reminder'=>'tasks.create',
                default=>'',
            };
        }
        return match ($action) {
            'header_search','client_panels','property_search'=>'clients.view',
            'upload_portfolio_floor_plan','save_portfolio_property_fields','add_note','edit_note','save_client_profile','convert_to_client','property_instruction',
            'delete_property_instruction','repeat_enquiry_review','create_portfolio_token','update_portfolio_token',
            'theme_portfolio_add_property','theme_portfolio_remove_property','refresh_theme_portfolio_url'=>'clients.edit',
            'reassign_client_advisor'=>'clients.reassign',
            'pipeline_export_csv'=>'clients.export',
            'save_party_status','pipeline_save_view','pipeline_delete_view','pipeline_move_stage',
            'create_deal','update_deal','delete_deal'=>'pipeline.edit',
            'add_reminder'=>'tasks.create',
            'mark_reminder_done','update_reminder_status','update_reminder_due_at','reminder_status_ajax'=>'tasks.edit',
            'whatsapp_logs_table'=>'logs.view',
            default=>'',
        };
    }

    public static function guardAction(): void
    {
        $r = self::current();
        if ($r === null) return;
        if (defined('WP_ADMIN') && WP_ADMIN && !current_user_can('pera_identity_editorial_admin') && !wp_doing_ajax() && !defined('WP_CLI')
            && !in_array($GLOBALS['pagenow'] ?? '', ['admin-post.php','admin-ajax.php'],true)) {
            wp_safe_redirect(home_url('/workspace/'));
            exit;
        }
        $name = $_REQUEST['action'] ?? '';
        if (!is_string($name)) return;
        $name = sanitize_text_field(wp_unslash($name));
        if (str_starts_with($name,'pera_crm_')) $name = substr($name,9);
        elseif (str_starts_with($name,'peracrm_')) $name = substr($name,8);
        else return;
        $key = self::crmAction($name, wp_unslash($_POST));
        if (!$key || !self::allows($r, 'crm.' . $key)) self::deny();
        if (str_starts_with($name, 'pipeline_') && !self::allows($r, 'crm.pipeline.view')) self::deny();
    }

    public static function pages(array $pages): array
    {
        $r = self::current();
        if ($r === null) return $pages;
        $map = [
            'home'=>'desk.view', 'clients'=>'desk.view', 'schedule'=>'desk.view', 'responses'=>'desk.view',
            'calendar'=>'desk.view', 'messages'=>'desk.view', 'pipeline'=>'desk.view',
            'buildings'=>'inventory.view', 'inventory'=>'inventory.view', 'manage'=>'inventory.edit',
            'presentation'=>'presentation.view', 'reservations'=>'reservations.view', 'reports'=>'reports.view',
            'plans'=>'payment_plans.edit',
        ];
        foreach ($pages as $page=>$label) {
            if (!isset($map[$page]) || !self::allows($r, 'portal.'.$map[$page])) unset($pages[$page]);
        }
        return $pages;
    }

    public static function building(array $r, int $building): bool
    {
        return $building > 0 && (($r['buildings'] ?? null) === 'all'
            || (is_array($r['buildings'] ?? null) && in_array($building, $r['buildings'], true)));
    }

    public static function parentOf(int $unit): int
    {
        $floor = absint(get_post_meta($unit, 'floor', true));
        return $floor ? absint(get_post_meta($floor, 'building', true)) : 0;
    }

    public static function portalRequest(array $r, string $path, $request): bool
    {
        $allow = static fn($key)=>self::allows($r, 'portal.'.$key);
        $write = !in_array($request->get_method(), ['GET','HEAD'], true);
        $body = $request->get_json_params();
        $limited = ($r['buildings'] ?? null) !== 'all';
        $building = absint($request->get_param('building_id'));
        $unit = absint($request->get_param('unit_id'));
        $floor = absint($request->get_param('floor_id'));
        if (!$allow('inventory.view')) return false;
        if ($limited) {
            if ($building && !self::building($r, $building)) return false;
            if ($floor && !self::building($r, absint(get_post_meta($floor,'building',true)))) return false;
            if ($unit && !self::building($r, self::parentOf($unit))) return false;
            if ($path === 'comparison') {
                foreach (explode(',',(string)$request->get_param('ids')) as $id) {
                    if (!self::building($r, self::parentOf(absint($id)))) return false;
                }
            } elseif (in_array($path, ['floor','units'], true)) {
                if (!$floor) return false;
            } elseif (in_array($path, ['floors','unit-search','architecture'], true)) {
                if (!$building) return false;
            } elseif (in_array($path, ['quotes','reservations'], true)) {
                if ($write && !$unit) return false;
                if ($request->get_param('desk_client')) return false;
            } else return false;
        }
        if (preg_match('~^quotes/[0-9]+/revoke$~D', $path)) return $allow('quotes.revoke');
        return match ($path) {
            'units','floors','floor','unit-search','architecture','comparison'=>!$write,
            'quotes'=>$allow('quotes.create') && (!$request->get_param('desk_client') || $allow('desk.view')),
            'reservations'=>!$write ? $allow('reservations.view') :
                ((!$request->get_param('desk_client') || $allow('desk.view')) && match ($body['operation'] ?? '') {
                    'hold'=>$allow('reservations.create'), 'release'=>$allow('reservations.cancel'), default=>false,
                }),
            'clients','responses','office/messages','office/calendar','office/pipeline'=>$allow($write?'desk.edit':'desk.view'),
            'office/presentation'=>$allow($write?'presentation.edit':'presentation.view'),
            'office/inventory','office/stock'=>$allow('inventory.edit'),
            'office/plans'=>$allow('payment_plans.edit'),
            default=>false,
        };
    }

    public static function rest($result, $handler, $request)
    {
        $r = self::current();
        if ($r === null || is_wp_error($result)) return $result;
        $route = strtolower(trim($request->get_route(), '/'));
        $portal = (defined('PERA_PORTAL_REST_NAMESPACE') ? PERA_PORTAL_REST_NAMESPACE : 'pera-portal/v1').'/';
        if (str_starts_with($route, $portal)) {
            $ok = self::portalRequest($r, substr($route, strlen($portal)), $request);
        } elseif (str_starts_with($route, 'peracrm/v1/')) {
            $ok = self::allows($r, $route === 'peracrm/v1/deals' ? 'crm.pipeline.view' : 'crm.clients.view');
        } else return $result;
        return $ok ? $result : new \WP_Error('pera_staff_denied','Staff permission required.', ['status'=>403]);
    }
}
