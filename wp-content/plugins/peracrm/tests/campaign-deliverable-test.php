<?php
/** Synthetic renderer/capture contracts. No tokens, recipient input or network. */
require __DIR__.'/campaign-snapshots-test.php';
$deliverable_model=$saved['payload']['content']['model'];
$deliverable_model['subject']='Subject <script> & "quoted"';
$deliverable_model['main_text']='Text <img src=x onerror=evil> & details';
$deliverable_model['blocks']=[
    ['type'=>'article','title'=>'Story <b> & news','excerpt'=>'Story summary','language'=>'en','url'=>'https://example.org/story?a=1&b=2','image'=>'https://example.org/image.jpg','alt'=>'An "image" <tag>'],
    ['type'=>'property','title'=>'Property','excerpt'=>'Property summary','language'=>'en','url'=>'https://example.org/property','image'=>'','alt'=>'','property'=>['summary'=>'2 beds · Size 80 m² · Price USD 200,000']],
    ['type'=>'cta','label'=>'Read "more" & enjoy','url'=>'https://example.org/contact'],
];
campaign_expect(!function_exists('pera_get_whatsapp_url'), 'theme helper absent in standalone CRM');
$default_whatsapp = 'https://wa.me/905452054356';
campaign_expect(peracrm_campaign_footer_links()['WhatsApp'] === $default_whatsapp, 'standalone CRM keeps the default WhatsApp destination when unset');
peracrm_with_target_blog(static function () { update_option('pera_whatsapp_number', '   '); });
campaign_expect(peracrm_campaign_footer_links()['WhatsApp'] === $default_whatsapp, 'standalone CRM uses the default for blank input');
update_option('pera_whatsapp_number', '905551234567');
peracrm_with_target_blog(static function () {
    update_option('pera_whatsapp_number', '+90 (534) 701-4444');
});
$expected_whatsapp = 'https://wa.me/905347014444';
campaign_expect(peracrm_campaign_footer_links()['WhatsApp'] === $expected_whatsapp, 'standalone CRM reads the configured target-site number');
require dirname($root, 2).'/themes/hello-elementor-child/inc/whatsapp-helpers.php';
campaign_expect(esc_url_raw('https://wa.me/'.pera_get_default_whatsapp_number()) === $default_whatsapp, 'standalone CRM and theme defaults agree');
$output=peracrm_campaign_render($deliverable_model,'deliverable_v2');
campaign_expect(str_contains($output['html'], 'href="'.$expected_whatsapp.'" aria-label="WhatsApp Pera Property"') && str_contains($output['text'], 'WhatsApp: '.$expected_whatsapp), 'campaign footer uses the target-site setting in HTML and plain text');
campaign_expect(str_contains($output['html'],'pera-email-logo.png') && str_contains($output['html'],'alt="Pera Property"') && !str_contains($output['html'],'PERA · Property &amp; perspective'), 'PNG logo replaces text masthead');
campaign_expect(!str_contains($output['html'],esc_html($deliverable_model['sender'])) && !str_contains($output['text'],$deliverable_model['sender']) && !str_contains($output['html'],'Reply-to:'), 'sender and reply-to stay out of message body');
campaign_expect(strpos($output['html'],'pera-email-logo.png')<strpos($output['html'],'<h2'), 'branded header retains subject');
foreach (peracrm_campaign_footer_links() as $label=>$url) {
    campaign_expect(str_contains($output['html'],'href="'.$url.'"') && str_contains($output['text'],$label.': '.$url),'corporate social destination in HTML and plain text: '.$label);
}
campaign_expect(strpos($output['html'],'Connect with Pera Property')<strpos($output['html'],'pera-email-footer-logo.png') && strpos($output['html'],'pera-email-footer-logo.png')<strpos($output['html'],esc_html($deliverable_model['footer'])),'social panel precedes the small logo/company heading and legal footer');
$preview=peracrm_campaign_render($deliverable_model);
campaign_expect(!str_contains($preview['html'],'<a href=') && str_contains($preview['html'],'Connect with Pera Property'),'corporate footer previews remain inert');
$slots=peracrm_campaign_deliverable_slots();
peracrm_campaign_deliverable_validate($output,$slots);
campaign_expect(substr_count($output['html'],'<a href=')===10 && count($output['destinations'])===3, 'content, corporate footer and two typed slots are HTML links');
campaign_expect(str_contains($output['html'],'href="https://example.org/story?a=1&amp;b=2"') && str_contains($output['html'],'alt="An &quot;image&quot; &lt;tag&gt;"') && !str_contains($output['html'],'<script>') && str_contains($output['html'],'&lt;img src=x onerror=evil&gt;'), 'HTML body, link labels, attributes and query separators escaped');
foreach ($output['destinations'] as $link) {
    campaign_expect(str_contains($output['text'],$link['url']) && str_contains($output['html'],esc_attr($link['url'])), 'HTML/text have identical public destination');
}
campaign_expect(strpos($output['text'],'Story summary')<strpos($output['text'],'Property summary') && strpos($output['text'],'Property summary')<strpos($output['text'],'Read "more"') && str_contains($output['text'],'Size 80 m²') && str_contains($output['text'],$deliverable_model['main_text']), 'coherent ordered text and property details');
foreach (['DRAFT PREVIEW','REVIEWED CONTENT','navigation disabled','No email is sent','Placeholder links only'] as $copy) { campaign_expect(!str_contains($output['text'],$copy) && !str_contains($output['html'],$copy), 'staff-only copy absent from deliverable'); }
foreach (['javascript:alert(1)','data:text/html,x','https://user:pass@example.org','https://127.0.0.1/x','http://127.1/','http://0177.0.0.1/','http://0x7f.0.0.1/','https://localhost./','https://example.org/?token=secret','https://example.org/" onmouseover="evil','https://example.org/\\evil',"https://example.org/x\r\ny"] as $url) {
    $bad=$deliverable_model; $bad['blocks'][0]['url']=$url;
    campaign_expect(snapshot_rejects(fn()=>peracrm_campaign_render($bad,'deliverable_v2')), 'unsafe deliverable destination fails closed');
}
$bad_image=$deliverable_model; $bad_image['blocks'][0]['image']='http://127.1/private.jpg';
campaign_expect(snapshot_rejects(fn()=>peracrm_campaign_render($bad_image,'deliverable_v2')), 'noncanonical private image URL denied');
foreach (['subject','footer','main_text','sender'] as $key) {
    $bad=$deliverable_model; $bad[$key]='Injected {{recipient_unsubscribe_url}}';
    campaign_expect(snapshot_rejects(fn()=>peracrm_campaign_render($bad,'deliverable_v2')), 'author slot injection denied in '.$key);
}
foreach ([
    str_replace('href="{{recipient_preferences_url}}"','title="{{recipient_preferences_url}}"',$output['html']),
    $output['html'].'{{recipient_unsubscribe_url}}',
    str_replace('{{recipient_preferences_url}}','https://example.org/private',$output['html']),
    $output['html'].'{{unknown}}',
] as $html) { campaign_expect(snapshot_rejects(fn()=>peracrm_campaign_deliverable_validate(array_replace($output,['html'=>$html]),$slots)), 'missing, duplicate, unknown or wrong-context HTML slots denied'); }
$bad_text=str_replace("\n{{recipient_preferences_url}}\n",' inline {{recipient_preferences_url}} ',$output['text']);
campaign_expect(snapshot_rejects(fn()=>peracrm_campaign_deliverable_validate(array_replace($output,['text'=>$bad_text]),$slots)), 'inline text slot denied');
foreach (['purpose'=>'unsubscribe','html_context'=>'raw_html','scheme'=>'http','binding'=>'subscriber'] as $key=>$value) {
    $bad=$slots; $bad['recipient_preferences_url'][$key]=$value;
    campaign_expect(snapshot_rejects(fn()=>peracrm_campaign_deliverable_validate($output,$bad)), 'slot definition drift denied: '.$key);
}
$hash=hash('sha256',wp_json_encode($output));
$preview=peracrm_campaign_staff_preview_html($output['html']);
campaign_expect(!preg_match('/<a\b|href=/i',$preview) && str_contains($preview,'Story &lt;b&gt;') && $hash===hash('sha256',wp_json_encode($output)), 'preview removes navigation without mutating captured output');
// Historical review-only bytes decode exactly, regardless of today's renderer.
$historical_content=['schema_version'=>1,'template_version'=>1,'output'=>['html'=>'<p>REVIEWED CONTENT</p>','text'=>'Historical review-only bytes']];
$historical_payload=['schema_version'=>1,'state'=>'unpublished_content','content'=>$historical_content];
$historical=array_replace($saved,['payload_json'=>wp_json_encode($historical_payload),'content_hash'=>hash('sha256',wp_json_encode($historical_content))]);
unset($historical['payload']);
$decoded=peracrm_with_target_blog(fn()=>peracrm_campaign_snapshot_decode($historical));
campaign_expect($decoded['payload']===$historical_payload && $decoded['payload_json']===$historical['payload_json'] && $decoded['content_hash']===$historical['content_hash'] && !isset($decoded['payload']['content']['slots']), 'historical v1 bytes/hash preserved without silent upgrade');
// Restore fixture state for fresh proofs, then sign drift as if a previous renderer issued it.
$GLOBALS['snapshot_configuration']=$original_configuration;
$GLOBALS['wpdb']->tables=[];
$fresh=peracrm_campaign_snapshot_review(10,2,$document);
$fresh_binding=peracrm_campaign_audience_unpack($fresh['review_proof']);
foreach (['renderer_version'=>'old_renderer','slots'=>[], 'output'=>array_replace($fresh['content']['output'],['text'=>'Old output']), 'configuration'=>[]] as $key=>$value) {
    $old=$fresh['content']; $old[$key]=$value;
    $proof=array_replace($fresh_binding,['content_hash'=>hash('sha256',wp_json_encode($old))]);
    campaign_expect(is_wp_error(peracrm_campaign_snapshot_capture(10,2,$document,peracrm_campaign_audience_pack($proof),$nonce)) && campaign_count('peracrm_campaign_content_snapshots')===0, 'stale approval rejects changed '.$key);
}
$old_proof=array_replace($fresh_binding,['purpose'=>'content_review_v1','version'=>1]);
campaign_expect(is_wp_error(peracrm_campaign_snapshot_capture(10,2,$document,peracrm_campaign_audience_pack($old_proof),$nonce)), 'v1 review proof cannot approve v2 capture');
$captured=peracrm_campaign_snapshot_capture(10,2,$document,$fresh['review_proof'],$nonce);
campaign_expect(!is_wp_error($captured) && $captured['payload']['schema_version']===2 && $captured['payload']['content']['slots']===$slots && str_contains($captured['payload']['content']['output']['html'],'href="https://example.org/story"'), 'fresh v2 approval captures exact linked template and slot contract');
echo "PASS deliverable rendering, slot contexts, immutable approval and historical compatibility\n";

// Optional image diagnostics belong to staff, never recipient HTML or text.
require_once $root.'/inc/campaigns/freeze-ui.php';
foreach (['article','property'] as $kind) {
    foreach (['missing_image','missing_translated_alt','translated_alt'] as $case) {
        $image_model=$deliverable_model;
        $image_model['language']='de';
        $block=$deliverable_model['blocks'][$kind==='article' ? 0 : 1];
        $block['language']='de';
        $block['image']=$case==='missing_image' ? '' : 'https://example.org/image.jpg';
        $block['alt']=$case==='translated_alt' ? 'Übersetztes "Bild" & Ansicht' : '';
        $block['image_notice']=$case==='missing_translated_alt' ? 'Image description unavailable for requested language.' : '';
        $image_model['blocks']=[$block];
        $delivery=peracrm_campaign_render($image_model,'deliverable_v2');
        peracrm_campaign_deliverable_validate($delivery,$slots);
        foreach (['html','text'] as $part) {
            campaign_expect(!str_contains($delivery[$part],'Image unavailable.') && !str_contains($delivery[$part],'Image description unavailable'), $kind.' '.$case.' excludes diagnostics from deliverable '.$part);
            campaign_expect(str_contains($delivery[$part],$part==='html' ? esc_attr($block['url']) : $block['url']), $kind.' '.$case.' keeps destination in '.$part);
        }
        $staff_content=array_replace($fresh['content'],['model'=>$image_model,'output'=>$delivery]);
        $before_staff=wp_json_encode($staff_content);
        ob_start(); peracrm_campaign_freeze_output($staff_content); $staff=ob_get_clean();
        $review_output=peracrm_campaign_render($image_model,'review_v1');
        $diagnostic=$case==='missing_image' ? 'Image unavailable.' : $block['image_notice'];
        if ($diagnostic!=='') {
            campaign_expect(str_contains($staff,$diagnostic) && str_contains($review_output['html'],$diagnostic) && str_contains($review_output['text'],$diagnostic), $kind.' '.$case.' retains diagnostic in staff and review-v1 output');
        } else {
            campaign_expect(str_contains($delivery['html'],'alt="'.esc_attr($block['alt']).'"') && str_contains($delivery['text'],$block['alt']), $kind.' translated alt remains escaped in HTML and coherent in text');
        }
        campaign_expect(wp_json_encode($staff_content)===$before_staff, 'staff diagnostics do not mutate captured '.$kind.' '.$case);
        if ($kind==='property') { campaign_expect(str_contains($delivery['text'],'Size 80 m²'), 'image diagnostics filtering keeps property summary'); }
    }
}
// A pre-fix v2 capture containing diagnostics is read verbatim, not cleaned on read.
$old_content=$fresh['content'];
$old_content['output']['html'].='<p>Image unavailable.</p>';
$old_content['output']['text'].="\nImage unavailable.";
$old_payload=['schema_version'=>2,'state'=>'unpublished_content','content'=>$old_content];
$old_row=array_replace($saved,['payload_json'=>wp_json_encode($old_payload),'content_hash'=>hash('sha256',wp_json_encode($old_content))]);
$old_decoded=peracrm_with_target_blog(fn()=>peracrm_campaign_snapshot_decode($old_row));
campaign_expect($old_decoded['payload_json']===$old_row['payload_json'] && $old_decoded['content_hash']===$old_row['content_hash'] && $old_decoded['payload']===$old_payload, 'pre-fix v2 diagnostic bytes and hash preserved exactly');
echo "PASS image diagnostics isolated from deliverable HTML/text with historical v2 compatibility\n";

$formatted=$deliverable_model;
$formatted['text_format']='basic_v1';
$formatted['introduction']='**Bold** and *italic* [large]Large[/large] <script>unsafe</script>';
$formatted['blocks']=[['type'=>'cta','heading'=>'Rent your apartment','text'=>'Help for overseas owners','label'=>'Discuss rentals','url'=>'https://example.org/rent']];
$rich=peracrm_campaign_render($formatted,'deliverable_v2');
campaign_expect(str_contains($rich['html'],'<strong>Bold</strong>') && str_contains($rich['html'],'<em>italic</em>') && str_contains($rich['html'],'font-size:20px') && !str_contains($rich['html'],'<script>'),'basic formatting renders only fixed escaped HTML');
campaign_expect(str_contains($rich['text'],'Bold and italic Large <script>unsafe</script>') && !str_contains($rich['text'],'**'),'plain-text alternative removes formatting syntax');
campaign_expect(str_contains($rich['html'],'Rent your apartment</h2>') && str_contains($rich['html'],'Help for overseas owners') && str_contains($rich['html'],'>Discuss rentals</a>'),'CTA heading, supporting text and button label remain distinct');
$legacy=peracrm_campaign_render(array_replace($formatted,['text_format'=>'plain']),'deliverable_v2');
campaign_expect(str_contains($legacy['html'],'**Bold**') && !str_contains($legacy['html'],'<strong>Bold</strong>'),'legacy plain text never changes interpretation');

// Optional authored sections consume no padded table row when blank.
$with_sections=array_replace($deliverable_model,['introduction'=>'Intro paragraph','main_text'=>'Main paragraph']);
foreach (['review_v1','deliverable_v2'] as $mode) {
    $filled=peracrm_campaign_render($with_sections,$mode);
    foreach (['introduction','main_text'] as $key) {
        foreach (['', " \n\t "] as $blank) {
            $omitted=peracrm_campaign_render(array_replace($with_sections,[$key=>$blank]),$mode);
            campaign_expect(substr_count($filled['html'],'<tr>')===substr_count($omitted['html'],'<tr>')+1,
                'blank '.$key.' adds no padded row in '.$mode);
            campaign_expect(str_contains($omitted['html'],$key==='introduction' ? 'Main paragraph' : 'Intro paragraph'),
                'omitting '.$key.' retains the other section in '.$mode);
        }
    }
    $neither=peracrm_campaign_render(array_replace($with_sections,['introduction'=>'','main_text'=>'']),$mode);
    campaign_expect(substr_count($filled['html'],'<tr>')===substr_count($neither['html'],'<tr>')+2,
        'both optional sections can be omitted in '.$mode);
}
