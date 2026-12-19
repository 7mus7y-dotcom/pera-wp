<?php
defined('ABSPATH') || exit;

function pera_portal_can_edit_plans($id)
{
    return current_user_can('edit_post', $id) &&
        (current_user_can('manage_options') || current_user_can('pera_portal_manage_payment_plans'));
}

add_action('add_meta_boxes_pera_building', static function ($post) {
    if (pera_portal_can_edit_plans($post->ID)) {
        add_meta_box('pera-payment-plans', 'Portal payment plans', 'pera_portal_payment_editor', 'pera_building', 'normal', 'high');
    }
});

function pera_portal_payment_editor($post)
{
    $saved = get_post_meta($post->ID, '_pera_payment_rules', true) ?: [];
    $rows = $saved ?: [
        ['label'=>'Cash', 'discount_bp'=>0, 'deposit_bp'=>10000, 'months'=>0],
        ['label'=>'12 months', 'discount_bp'=>0, 'deposit_bp'=>5000, 'months'=>12],
        ['label'=>'24 months', 'discount_bp'=>0, 'deposit_bp'=>4000, 'months'=>24],
    ];
    $rows[] = ['label'=>'', 'discount_bp'=>0, 'deposit_bp'=>0, 'months'=>12];
    wp_nonce_field('pera_plans_' . $post->ID, 'pera_plan_nonce');
    ?>
    <p>Enable the approved options for this building. The deposit applies after the discount. Use 100% upfront and zero months for cash.</p>
    <p>With any option enabled, new quotes must use an approved plan. Disable all options to return to manual pricing. Existing quotes stay unchanged.</p>
    <div style="overflow:auto">
    <table class="widefat striped">
        <thead><tr><th>Active</th><th>Client-facing name</th><th>Discount %</th><th>Upfront %</th><th>Months</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $i => $row) : $key = 'pera_plans[' . $i . ']'; ?>
            <tr>
                <td><input aria-label="Active" type="checkbox" name="<?php echo esc_attr($key); ?>[active]" value="1" <?php checked(isset($saved[$i])); ?>></td>
                <td><input aria-label="Plan name" type="text" maxlength="80" name="<?php echo esc_attr($key); ?>[label]" value="<?php echo esc_attr($row['label']); ?>"></td>
                <?php foreach (['discount','deposit','months'] as $field) :
                    $is_months = $field === 'months';
                    $amount = $is_months ? $row['months'] : $row[$field . '_bp'] / 100;
                    ?>
                    <td><input style="width:85px" type="number" min="0" max="<?php echo $is_months ? 360 : ($field === 'discount' ? '99.99' : 100); ?>"
                        step="<?php echo $is_months ? '1' : '0.01'; ?>" aria-label="<?php echo esc_attr($field); ?>"
                        name="<?php echo esc_attr($key . '[' . $field . ']'); ?>" value="<?php echo esc_attr($amount); ?>"></td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <p>Save to apply active rows and make another blank row available. Unchecked rows are discarded.</p>
    <input type="hidden" name="pera_plans_complete" value="1">
    <?php
}

add_action('save_post_pera_building', static function ($id) {
    if (empty($_POST['pera_plan_nonce']) || empty($_POST['pera_plans_complete']) || !is_array($_POST['pera_plans'] ?? null) ||
        wp_is_post_autosave($id) || wp_is_post_revision($id) || !pera_portal_can_edit_plans($id) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['pera_plan_nonce'])), 'pera_plans_' . $id)) {
        return;
    }
    $rules = pera_portal_validate_plans(wp_unslash($_POST['pera_plans']));
    if (is_wp_error($rules)) {
        wp_die(esc_html($rules->get_error_message() . ' Previous payment plans were retained.'), 'Payment plans', ['back_link'=>true, 'response'=>400]);
    }
    update_post_meta($id, '_pera_payment_rules', wp_slash($rules));
});
