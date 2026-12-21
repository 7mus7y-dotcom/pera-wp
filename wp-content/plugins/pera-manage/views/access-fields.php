<?php
use Pera\Core\AccessPlans;
defined('ABSPATH') || exit;
$labels = ['crm' => 'CRM', 'portal' => 'Portal', 'website' => 'Website'];
$toggle = static function ($key, $label) use ($rules) {
    echo '<label><input type="checkbox" name="keys[]" value="' . esc_attr($key) . '" '
        . checked(isset($rules[$key]), true, false) . '> ' . esc_html($label) . '</label>';
};
?>
    <div class="pera-grid pm-stats">
    <?php foreach ($labels as $app => $label) : ?>
        <div class="pera-card pm-action">
            <?php $toggle($app, $label); ?>
            <output data-preview="<?php echo esc_attr($app); ?>" aria-live="polite"></output>
        </div>
    <?php endforeach; ?>
    </div>
    <p>CRM needs Clients → View. Portal needs Inventory → View. Select View alongside other actions wherever it is available. Unchecked sections are excluded on save.</p>
    <?php foreach (AccessPlans::permissions()->catalog() as $app => $modules) : ?>
        <section data-app="<?php echo esc_attr($app); ?>">
            <h2 class="pera-heading"><?php echo esc_html($labels[$app]); ?></h2>
            <div class="pm-table-wrap">
                <table class="pera-table pm-table" aria-label="<?php echo esc_attr($labels[$app]); ?>">
                    <thead><tr><th scope="col">Module</th><th scope="col">Allowed actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($modules as $module => $actions) : ?>
                        <tr>
                            <td><?php $toggle("$app.$module", $module === 'desk' ? 'Sales desk' : ucwords(str_replace('_', ' ', $module))); ?></td>
                            <td><div class="pera-row">
                            <?php foreach ($actions as $action) $toggle("$app.$module.$action", ucfirst($action)); ?>
                            </div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endforeach; ?>
