<?php
if (!defined('ABSPATH')) { exit; }

/** Current editable draft model, not a snapshot. No subscriber data or public tokens. */
function peracrm_campaign_render_model($input, $configuration = null)
{
    peracrm_campaign_drafts_require(true);
    $doc=peracrm_campaign_draft_document($input);
    // Snapshot callers supply the exact approved document bound to their review.
    // Ordinary editable previews still resolve the current configuration here.
    if ($configuration === null) { $configuration=peracrm_campaign_configuration()['document']; }
    $model=['template_version'=>1,'subject'=>$doc['subject'],'preheader'=>$doc['preheader'],'language'=>$doc['language'],'introduction'=>$doc['introduction'],'main_text'=>$doc['main_text'],'sender'=>'','footer'=>$configuration['footer_approved'] ? $configuration['footer'] : '', 'blocks'=>[], 'notices'=>peracrm_campaign_draft_missing($doc,$configuration)];
    foreach ($configuration['senders'] as $sender) {
        if ($sender['id']===$doc['sender_id'] && $sender['approved']) { $model['sender']=$sender['name'].' <'.$sender['email'].'> · Reply-to: '.$sender['reply_to']; }
    }
    return peracrm_with_target_blog(static function () use ($doc,$model) {
        $model['text_format']=$doc['text_format'] ?? 'plain';
        $ids=[];foreach ($doc['blocks'] as $b) { if (isset($b['id'])) { $ids[]=$b['id']; } }
        if ($ids) { _prime_post_caches($ids,false,true); }
        foreach ($doc['blocks'] as $b) {
            if (in_array($b['type'],['article','property'],true)) { $b=peracrm_campaign_content_resolve_target($b['type'],$b['id'],$doc['language']); }
            elseif ($b['type']==='cta') { $b['url']=peracrm_campaign_public_url($b['url']); if ($b['url']==='') { $b['notice']='CTA public destination unavailable.'; } }
            $model['blocks'][]=$b;
        }
        return $model;
    });
}

/** HTML and text both consume this same normalized section list, in the same order. */
function peracrm_campaign_render($model, $format = 'review_v1')
{
    if (!in_array($format, ['review_v1', 'deliverable_v2'], true)) { throw new InvalidArgumentException('Unsupported renderer.'); }
    $deliverable = $format === 'deliverable_v2';
    if ($deliverable) { peracrm_campaign_deliverable_model_validate($model); }
    $captured=($model['content_context'] ?? '')==='immutable_capture';
    $sections=[['brand'=>true,'text'=>$captured ? 'REVIEWED CONTENT · Prepared immutable revision. No email is sent. Domain/provider readiness unverified.' : 'DRAFT PREVIEW · Current editable content. Domain/provider readiness unverified.'],['heading'=>$model['subject'] ?: 'Subject missing','text'=>$model['preheader']]];
    foreach (['introduction','main_text'] as $key) {
        if (trim((string)($model[$key] ?? '')) !== '') {
            $sections[]=['text'=>$model[$key],'format'=>$model['text_format'] ?? 'plain'];
        }
    }
    if ($deliverable) { $sections[0] = ['brand'=>true]; }
    foreach ($model['notices'] as $notice) { $sections[]=['text'=>'Missing: '.$notice]; }
    $destinations=[];
    foreach ($model['blocks'] as $block) {
        $type=$block['type'];
        if (isset($block['notice'])) { $sections[]=['heading'=>ucfirst($type).' block','text'=>$block['notice']];continue; }
        if ($type==='text') { $sections[]=['heading'=>$block['heading'],'text'=>$block['text']];continue; }
        if ($type==='cta') { $section=['heading'=>$block['heading'] ?? $block['label'],'text'=>$block['text'] ?? '','url'=>$block['url'],'button_label'=>$block['label']]; }
        else {
            $section=['heading'=>$block['title'],'text'=>$block['excerpt']."\nLanguage: ".$block['language'],'url'=>$block['url'],'image'=>$block['image'],'alt'=>$block['alt']];
            if (!$deliverable && !empty($block['image_notice'])) { $section['text'].="\n".$block['image_notice']; }
            if (!$deliverable && $block['image']==='') { $section['text'].="\nImage unavailable."; }
            if ($type==='property') { $section['property_card']=true; $section['details']=$block['property']['summary'] ?? $block['property']['notice']; }
        }
        $sections[]=$section;
        if (!empty($section['url'])) { $destinations[]=['label'=>$section['heading'] ?: 'Content destination','url'=>$section['url']]; }
    }
    $sections[]=['heading'=>'Pera Property','text'=>$model['footer'] ?: 'Approved mandatory identity/address footer missing.','footer'=>true];
    if ($deliverable) {
        foreach (peracrm_campaign_deliverable_slots() as $name=>$slot) {
            $sections[] = ['heading'=>$slot['label'], 'text'=>'', 'slot'=>$name];
        }
    } else {
        $sections[]=['text'=>'Preferences: {{recipient_preferences_url}}' . "\nUnsubscribe: {{recipient_unsubscribe_url}}\nPlaceholder links only. No subscriber data or public tokens are issued.\n" . ($captured ? 'Content bytes and image URLs are stored; image files are not frozen.' : 'Draft content and image URLs are live; image files are not frozen.')];
    }
    $html='<!doctype html><html lang="'.esc_attr($model['language'] ?: 'und').'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.esc_html($model['subject']).'</title></head><body style="margin:0;background:#f4f6fa;color:#152640;font-family:Arial,sans-serif;line-height:1.6"><table role="presentation" style="width:100%;border-collapse:collapse"><tr><td style="padding:24px 8px"><table role="presentation" style="width:100%;max-width:640px;margin:auto;background:#fff;border-top:6px solid #002d72;border-collapse:collapse;table-layout:fixed">';
    $text=[];
    foreach ($sections as $section) {
        $brand=!empty($section['brand']);
        $footer=!empty($section['footer']) || isset($section['slot']);
        $style=$footer?'padding:16px 24px;background:#f1f5fb;color:#526178;font-size:13px;':'padding:20px 24px;';
        if ($brand) { $style='padding:20px 24px;background:#002d72;color:#fff;font-size:12px;'; }
        if (!empty($section['property_card'])) { $style='padding:24px;background:#f1f5fb;'; }
        $html.='<tr><td style="'.$style.'overflow-wrap:anywhere;word-break:break-word">';
        if ($brand) {
            $logo=(defined('PERACRM_URL') ? PERACRM_URL : 'https://www.peraproperty.com/wp-content/plugins/peracrm').'/logos-icons/pera-email-logo.png';
            $html.='<table role="presentation" align="center" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;margin:0 auto 12px"><tr><td align="center" style="padding:0"><img src="'.esc_url($logo).'" alt="Pera Property" width="160" height="100" style="display:block;width:160px;max-width:100%;height:auto;border:0;margin:0"></td></tr><tr><td align="center" style="padding:6px 0 0;font-family:Arial,sans-serif;font-size:8px;line-height:10px;mso-line-height-rule:exactly;color:#fff">since 2016</td></tr></table>';
            $text[]='Pera Property';
            $text[]='since 2016';
        }
        if (!empty($section['footer'])) {
            $html.='<div style="margin:0 0 20px;padding:12px;background:#002d72;border-radius:8px"><p style="margin:0 0 12px;font-weight:700;color:#fff">Connect with Pera Property</p><table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse"><tr>';
            $text[]='Connect with Pera Property';
            $links=peracrm_campaign_footer_links();$index=0;
            foreach ($links as $label=>$url) {
                $icon=(defined('PERACRM_URL') ? PERACRM_URL : 'https://www.peraproperty.com/wp-content/plugins/peracrm').'/logos-icons/email-social-'.strtolower($label).'.png';
                $image='<img src="'.esc_url($icon).'" width="34" height="34" alt="'.esc_attr($label).'" style="display:block;width:34px;height:34px;border:0;color:#fff;font-size:10px">';
                $html.='<td style="padding:0 '.(++$index<count($links) ? '8' : '0').'px 0 0;vertical-align:middle">';
                $html.=$deliverable ? '<a href="'.esc_attr($url).'" aria-label="'.esc_attr($label.' Pera Property').'" style="display:inline-block;text-decoration:none">'.$image.'</a>' : '<span style="display:inline-block">'.$image.'</span>';
                $html.='</td>';$text[]=$label.': '.$url;
            }
            $html.='</tr></table></div>';
        }
        if (!empty($section['heading'])) {
            if (!empty($section['footer'])) {
                $footer_logo=(defined('PERACRM_URL') ? PERACRM_URL : 'https://www.peraproperty.com/wp-content/plugins/peracrm').'/logos-icons/pera-email-footer-logo.png';
                $html.='<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;margin:0 0 12px"><tr><td style="padding:0 10px 0 0;vertical-align:middle"><img src="'.esc_url($footer_logo).'" alt="" width="48" height="30" style="display:block;width:48px;height:30px;border:0"></td><td style="padding:0;vertical-align:middle"><h2 style="font-size:15px;line-height:1.3;margin:0;color:#002d72">'.esc_html($section['heading']).'</h2></td></tr></table>';
            } elseif (!isset($section['slot'])) { $html.='<h2 style="font-size:22px;line-height:1.3;margin:0 0 10px;color:#002d72">'.esc_html($section['heading']).'</h2>'; }
            $text[]=$section['heading'];
        }
        if (!empty($section['image']) && peracrm_campaign_public_url($section['image'])!=='') { $html.='<img src="'.esc_url($section['image']).'" alt="'.esc_attr($section['alt']).'" style="display:block;width:100%;max-width:592px;height:auto;border:0;border-radius:8px;margin:0 0 10px">'; $text[]='Image: '.$section['image'].' · '.$section['alt']; }
        if (!empty($section['text'])) { $html.='<p style="margin:0;white-space:pre-line">'.peracrm_campaign_basic_text($section['text'],($section['format'] ?? 'plain')==='basic_v1').'</p>'; $text[]=peracrm_campaign_basic_text($section['text'],($section['format'] ?? 'plain')==='basic_v1',true); }
        if (!empty($section['details'])) {
            $html.='<div style="margin:10px 0 0;padding:12px 16px;background:#fff;border:1px solid #d6dfed;border-radius:8px;font-size:14px">';
            foreach (explode("\n",$section['details']) as $detail) { $html.='<p style="margin:4px 0">'.esc_html($detail).'</p>'; }
            $html.='</div>';$text[]=$section['details'];
        }
        if (!empty($section['url']) && peracrm_campaign_public_url($section['url'])!=='') {
            // Use cell padding for the text/button gap: email clients can discard margins.
            $button_gap=(!empty($section['text']) || !empty($section['details'])) ? 10 : 0;
            $html.='<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse"><tr><td style="padding:'.$button_gap.'px 0 0">';
            // Captured delivery links remain functional; review-only rendering stays inert.
            if ($deliverable) {
                $html.='<a href="'.esc_attr($section['url']).'" style="display:inline-block;padding:10px 18px;background:#002d72;color:#fff;border-radius:4px">'.esc_html($section['button_label'] ?? ($section['heading'] ?: 'View content')).'</a>';
            } else {
                $html.='<span style="display:inline-block;padding:10px 18px;background:#002d72;color:#fff;border-radius:4px">'.esc_html($section['button_label'] ?? 'View content').' · navigation disabled</span>';
            }
            $html.='</td></tr></table>';
            if (isset($section['button_label']) && $section['button_label']!==$section['heading']) { $text[]=$section['button_label']; }
            $text[]=$section['url'];
        }
        if (isset($section['slot'])) {
            $marker='{{'.$section['slot'].'}}';
            $html.='<a href="'.$marker.'">'.esc_html($section['heading']).'</a>';
            $text[]=$marker;
        }
        $html.='</td></tr>';$text[]='';
    }
    return ['html'=>$html.'</table></td></tr></table></body></html>','text'=>implode("\n",$text),'destinations'=>$destinations,'template_version'=>$deliverable ? 2 : $model['template_version']];
}


/** Permanent corporate links; no recipient tracking or private tokens. */
function peracrm_campaign_footer_links()
{
    $whatsapp = peracrm_with_target_blog(static function () {
        if (function_exists('pera_get_whatsapp_url')) {
            return pera_get_whatsapp_url();
        }

        $configured_url = peracrm_whatsapp_url_from_phone(get_option('pera_whatsapp_number', ''));
        // Standalone CRM keeps the website default when no number is configured.
        return $configured_url ?: peracrm_whatsapp_url_from_phone('905452054356');
    });

    return [
        'WhatsApp'=>$whatsapp,
        'Instagram'=>'https://www.instagram.com/peraproperty/',
        'YouTube'=>'https://www.youtube.com/channel/UCCCiEx5X14mJizqXcsYh1fQ',
        'Facebook'=>'https://www.facebook.com/perapropertycom/',
        'LinkedIn'=>'https://www.linkedin.com/company/11316052/',
    ];
}

/** Immutable contract: URL values are absent from shared captures, never arbitrary HTML. */
function peracrm_campaign_deliverable_slots()
{
    return [
        'recipient_preferences_url'=>['type'=>'recipient_url', 'purpose'=>'preferences', 'scheme'=>'https', 'html_context'=>'quoted_href', 'text_context'=>'standalone_url', 'binding'=>'recipient_attempt', 'label'=>'Preferences'],
        'recipient_unsubscribe_url'=>['type'=>'recipient_url', 'purpose'=>'unsubscribe', 'scheme'=>'https', 'html_context'=>'quoted_href', 'text_context'=>'standalone_url', 'binding'=>'recipient_attempt', 'label'=>'Unsubscribe'],
    ];
}

/** Scan string values, never JSON punctuation from nested model objects. */
function peracrm_campaign_deliverable_has_slot($value)
{
    if (is_array($value)) {
        foreach ($value as $item) { if (peracrm_campaign_deliverable_has_slot($item)) { return true; } }
        return false;
    }
    return is_string($value) && (str_contains($value, '{{') || str_contains($value, '}}'));
}

/** Reject author-controlled interpolation and fail closed rather than omit bad links. */
function peracrm_campaign_deliverable_model_validate($model)
{
    $json=wp_json_encode($model);
    if (!is_string($json) || peracrm_campaign_deliverable_has_slot($model)
        || !empty($model['notices']) || empty($model['subject']) || empty($model['sender']) || empty($model['footer'])) {
        throw new InvalidArgumentException('Invalid deliverable model.');
    }
    foreach ($model['blocks'] as $block) {
        if (!in_array($block['type'] ?? '', ['text','cta','article','property'], true)) { throw new InvalidArgumentException('Unsupported deliverable block.'); }
        if (isset($block['notice'])) { throw new InvalidArgumentException('Incomplete deliverable block.'); }
        foreach (['url','image'] as $key) {
            if (empty($block[$key])) { continue; }
            $parts=wp_parse_url($block[$key]);
            $host=strtolower(trim($parts['host'] ?? '', '[]'));
            // Browsers normalize shortened/octal/hex IPv4 and trailing-dot hosts.
            // Do not let those spellings bypass the public-destination policy.
            $numeric=preg_match('/\A(?:0x[0-9a-f]+|[0-9]+)(?:\.(?:0x[0-9a-f]+|[0-9]+))*\z/i', $host);
            if (peracrm_campaign_public_url($block[$key]) === '' || str_ends_with($host, '.')
                || ($numeric && !filter_var($host,FILTER_VALIDATE_IP))) { throw new InvalidArgumentException('Unsafe deliverable URL.'); }
        }
        if (in_array($block['type'], ['article','property','cta'], true) && empty($block['url'])) { throw new InvalidArgumentException('Missing deliverable destination.'); }
    }
}

/** Exact slot schema and placement: no global replacement, tokens or recipient input here. */
function peracrm_campaign_deliverable_validate($output, $slots)
{
    if ($slots !== peracrm_campaign_deliverable_slots() || ($output['template_version'] ?? null) !== 2) { throw new InvalidArgumentException('Unsupported deliverable contract.'); }
    foreach (['html','text'] as $part) {
        $bytes=$output[$part] ?? null;
        if (!is_string($bytes) || $bytes === '' || strlen($bytes)>1048576 || preg_match('//u', $bytes)!==1 || str_contains($bytes, "\0")) { throw new InvalidArgumentException('Invalid deliverable output.'); }
        foreach ($slots as $name=>$slot) {
            $marker='{{'.$name.'}}';
            $context=$part==='html' ? '<a href="'.$marker.'">'.esc_html($slot['label']).'</a>' : $slot['label']."\n".$marker."\n";
            if (substr_count($bytes, $marker)!==1 || substr_count($bytes, $context)!==1) { throw new InvalidArgumentException('Invalid recipient slot context.'); }
            $bytes=str_replace($marker, '', $bytes);
        }
        if (str_contains($bytes, '{{') || str_contains($bytes, '}}')) { throw new InvalidArgumentException('Unknown recipient slot.'); }
    }
}

/** Display copy only. Captured HTML, text, destinations and hashes are never modified. */
function peracrm_campaign_staff_preview_html($html)
{
    // Renderer emits only these anchors. Historical v1 contains none. Remove all
    // anchor tags in the display projection, retaining their styles and escaped labels.
    return str_replace('</a>', '</span>', preg_replace('~<a href="[^"]*"([^>]*)>~', '<span$1>', $html));
}

/** Opt-in basic text syntax. Escape first; replacements contain fixed HTML only. */
function peracrm_campaign_basic_text(string $text,bool $formatted,bool $plain=false): string
{
    if (!$formatted) { return $plain ? $text : esc_html($text); }
    $value=$plain ? $text : esc_html($text);
    $rules=[
        '~\*\*([^*]+)\*\*~u'=>['<strong>$1</strong>','$1'],
        '~(?<!\*)\*([^*\n]+)\*(?!\*)~u'=>['<em>$1</em>','$1'],
        '~\[small\]([^\[]+)\[/small\]~u'=>['<span style="font-size:13px">$1</span>','$1'],
        '~\[large\]([^\[]+)\[/large\]~u'=>['<span style="font-size:20px">$1</span>','$1'],
    ];
    foreach ($rules as $pattern=>$replacement) { $value=preg_replace($pattern,$replacement[$plain ? 1 : 0],$value); }
    return $value;
}
