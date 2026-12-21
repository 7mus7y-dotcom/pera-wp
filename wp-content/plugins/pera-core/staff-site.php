<?php
namespace Pera\Core;

defined('ABSPATH') || exit;

/** Dedicated editor. No global edit_posts or upload_files grants. */
final class StaffSite
{
    private const TYPES = ['properties'=>'property','articles'=>'post','media'=>'attachment'];

    private static function owned(int $id, string $type)
    {
        $post = get_post($id);
        if (!$id || !$post || $post->post_type !== $type || (int)$post->post_author !== get_current_user_id()
            || !in_array($post->post_status,['draft','publish'],true) || $post->post_password !== '') Policy::deny();
        return $post;
    }

    private static function module($key): string
    {
        if (!is_string($key) || !isset(self::TYPES[$key]) || !post_type_exists(self::TYPES[$key])
            || !Policy::permitted("website.$key.view")) Policy::deny();
        return $key;
    }

    public static function submit(): void
    {
        check_admin_referer('pera_staff_site');
        $data = wp_unslash($_POST);
        $module = self::module($data['module'] ?? '');
        $action = $data['operation'] ?? '';
        if ($module==='media') {
            if ($action!=='upload' || !Policy::permitted('website.media.upload')) Policy::deny();
            $file = $_FILES['image'] ?? [];
            if (empty($file['tmp_name']) || !is_string($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])
                || !in_array(wp_get_image_mime($file['tmp_name']),['image/jpeg','image/png','image/webp'],true)) Policy::deny();
            require_once ABSPATH.'wp-admin/includes/file.php';
            require_once ABSPATH.'wp-admin/includes/image.php';
            require_once ABSPATH.'wp-admin/includes/media.php';
            $result = media_handle_upload('image',0,[],['test_form'=>false,
                'mimes'=>['jpg|jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp']]);
        } else {
            $type = self::TYPES[$module];
            $id = absint($data['item'] ?? 0);
            $post = $id ? self::owned($id,$type) : null;
            if (!in_array($action,['draft','publish'],true) || !Policy::permitted("website.$module.edit")) Policy::deny();
            if (($action==='publish' || ($post && $post->post_status==='publish')) && !Policy::permitted("website.$module.publish")) Policy::deny();
            if ($post && ($data['version']??'') !== self::version($post)) wp_die('This draft changed. Reload before editing.', '', ['response'=>409]);
            $title = is_string($data['title'] ?? null) ? sanitize_text_field($data['title']) : '';
            if (!$title || !is_string($data['copy'] ?? null)) wp_die('Enter a title and valid text.', '', ['response'=>400]);
            // Staff may enter body copy but cannot insert executable shortcodes or dynamic blocks.
            $copy = str_replace(['[',']'],['&#91;','&#93;'], sanitize_textarea_field($data['copy']));
            $save = $id ? 'wp_update_post' : 'wp_insert_post';
            $result = $save(wp_slash(['ID'=>$id,'post_type'=>$type,'post_author'=>get_current_user_id(),
                'post_title'=>str_replace(['[',']'],['&#91;','&#93;'],$title),'post_content'=>$copy,
                'post_status'=>$action]),true);
        }
        if (!$result || is_wp_error($result)) wp_die('Unable to save. Check the item and try again.', '', ['response'=>400]);
        wp_safe_redirect(add_query_arg(['module'=>$module,'saved'=>1],home_url('/manage/')),303);
        exit;
    }

    private static function version($post): string
    {
        return hash('sha256',serialize([$post->post_modified_gmt,$post->post_title,$post->post_content,$post->post_status]));
    }

    public static function render(): void
    {
        $modules = [];
        foreach (self::TYPES as $key=>$type) {
            if (post_type_exists($type) && Policy::permitted("website.$key.view")) $modules[$key] = $type;
        }
        if (!$modules) Policy::deny();
        $key = self::module($_GET['module'] ?? array_key_first($modules));
        $type = $modules[$key];
        $media = $key==='media';
        $edit = !$media && Policy::permitted("website.$key.edit");
        $publish = $edit && Policy::permitted("website.$key.publish");
        $id = absint($_GET['item'] ?? 0);
        $item = $id ? self::owned($id,$type) : null;
        if ($item && (!$edit || (!$publish && $item->post_status==='publish'))) Policy::deny();
        $url = add_query_arg('module',$key,home_url('/manage/'));
        $page = max(1,absint($_GET['pg']??1));
        $query = new \WP_Query(['post_type'=>$type,'post_status'=>$media?'inherit':['draft','publish'],
            'author'=>get_current_user_id(),'has_password'=>false,'posts_per_page'=>20,'paged'=>$page]);
        ?>
        <h1>Website</h1>
        <div class="pera-line">
        <?php foreach ($modules as $name=>$unused) : ?>
            <a href="<?php echo esc_url(add_query_arg('module',$name,home_url('/manage/'))); ?>"><?php echo esc_html(ucfirst($name)); ?></a>
        <?php endforeach; ?>
        </div>
        <p>Your own items only. The editor handles titles and plain text. Use the full listing workflow for prices, galleries and property details.</p>
        <?php if (isset($_GET['saved'])) echo '<p role="status">Saved.</p>'; ?>
        <?php if ($media ? Policy::permitted('website.media.upload') : $edit) : ?>
        <form method="post" enctype="multipart/form-data" class="pera-tile">
            <?php wp_nonce_field('pera_staff_site'); ?>
            <input type="hidden" name="module" value="<?php echo esc_attr($key); ?>">
            <?php if ($media) : ?>
                <label>JPEG, PNG or WebP<input type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label>
                <button name="operation" value="upload">Upload image</button>
            <?php else : ?>
                <input type="hidden" name="item" value="<?php echo $id; ?>">
                <input type="hidden" name="version" value="<?php echo $item ? esc_attr(self::version($item)) : ''; ?>">
                <label>Title<input name="title" value="<?php echo esc_attr($item->post_title??''); ?>" required></label>
                <label>Body text<textarea rows="8" name="copy"><?php echo esc_textarea($item->post_content??''); ?></textarea></label>
                <?php if (!$item || $item->post_status==='draft') : ?><button name="operation" value="draft">Save draft</button><?php endif; ?>
                <?php if ($publish) : ?><button name="operation" value="publish">Publish</button><?php endif; ?>
            <?php endif; ?>
        </form>
        <?php endif; ?>
        <h2>My <?php echo esc_html($key); ?></h2>
        <?php foreach ($query->posts as $post) : ?>
            <div class="pera-tile">
            <strong><?php echo esc_html($post->post_title); ?></strong>
            <?php if ($media) : ?>
                <a href="<?php echo esc_url(wp_get_attachment_url($post->ID)); ?>">View image</a>
            <?php else : ?>
                <?php echo esc_html($post->post_status); ?>
                <?php if ($edit && ($publish || $post->post_status==='draft')) : ?>
                    <a href="<?php echo esc_url(add_query_arg('item',$post->ID,$url)); ?>">Edit</a>
                <?php endif; ?>
                <details><summary>Read</summary><?php echo esc_html($post->post_content); ?></details>
            <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <?php if ($page>1) echo '<a href="'.esc_url(add_query_arg('pg',$page-1,$url)).'">Previous</a> '; ?>
        <?php if ($page<$query->max_num_pages) echo '<a href="'.esc_url(add_query_arg('pg',$page+1,$url)).'">Next</a>'; ?>
        <?php
    }
}
