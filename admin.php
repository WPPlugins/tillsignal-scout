<?php
namespace TillSignalScout;
defined('ABSPATH') || exit;
add_action('admin_menu',function(){
    add_submenu_page('woocommerce','TillSignal Scout','TillSignal Scout','manage_options','tssc',__NAMESPACE__.'\\dashboard');
});
function review(){
    $last=get_option('tssc_history',[])[0]??[];
    if(!function_exists('wp_ai_client_prompt') || empty($last) || !array_filter($last['rows'])) return 'Unavailable';
    try {
        $text=wp_ai_client_prompt('Explain these WooCommerce warnings in under 150 words. Separate observations from hypotheses. Give three read-only checks. No code. '.wp_json_encode(array_filter($last['rows'])))->generate_text();
        if(is_string($text) && trim($text)!==''){
            update_option('tssc_review',['time'=>$last['time'],'text'=>$text],false);
            return 'Review ready';
        }
    } catch(\Throwable $e){
        return 'Check the WordPress AI provider configuration';
    }
    return 'AI request failed';
}
add_action('admin_post_tssc',function(){
    if(!current_user_can('manage_options')) wp_die('Administrator access required.');
    check_admin_referer('tssc');
    $msg='Done';
    switch($_POST['task']??''){
        case 'save':
            $email=sanitize_email(wp_unslash($_POST['email']??''));
            if(!is_email($email)) wp_die('Enter a valid alert address.');
            $cfg=['email'=>$email,'product'=>absint($_POST['product']??0),'threshold'=>max(1,min(100,absint($_POST['threshold']??3))),
                'quiet'=>min(720,absint($_POST['quiet']??0)),'active'=>isset($_POST['active'])];
            update_option('tssc_config',$cfg,false);
            wp_clear_scheduled_hook(EVENT);
            if($cfg['active']) wp_schedule_event(time()+60,'hourly',EVENT);
            $msg='Settings saved';
            break;
        case 'scan': scan(); $msg='Check requested'; break;
        case 'mail': $msg=mail_to('Test alert','Test message from your store.')?'Test accepted by mailer':'Mail failed'; break;
        case 'review': $msg=review(); break;
    }
    set_transient('tssc_notice_'.get_current_user_id(),$msg,60);
    wp_safe_redirect(admin_url(ADMIN)); exit;
});
function form_start(){
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="tssc">';
    wp_nonce_field('tssc');
}
function dashboard(){
    wp_enqueue_style('tssc',plugins_url('watch.css',__FILE__),[],'0.1');
    $cfg=config();
    $history=get_option('tssc_history',[]);
    $last=$history[0]??null;
    $rows=$last['rows']??[];
    $issues=array_filter($rows);
    $next=wp_next_scheduled(EVENT);
    $ai=get_option('tssc_review',[]);
    ?>
    <div class="wrap tssc">
    <header><div><small>WOOCOMMERCE &nbsp; / &nbsp; STORE OPERATIONS</small>
    <h1>TillSignal Scout</h1></div>
    <?php form_start(); ?><button name="task" value="scan">Run checks</button></form></header>
    <?php $notice_key='tssc_notice_'.get_current_user_id();
    if($notice=get_transient($notice_key)){
        echo '<p role="status">'.esc_html($notice).'</p>';
        delete_transient($notice_key);
    } ?>
    <?php if($cfg['active'] && (!$next || $next<time()-1800)) echo '<p>Schedule missing or delayed. Check WP-Cron and save settings again.</p>'; ?>
    <div class="grid"><main>
    <section><small>LATEST CHECK</small>
    <h2><?php echo !$last?'Ready for your first scan':($issues?(count($issues)===1?'1 check needs review':count($issues).' checks need review'):'Enabled checks passed'); ?></h2>
    <?php if($last) echo esc_html(wp_date('j M Y · H:i T',$last['time']).' · '.($last['id']?'Product #'.$last['id']:'Cart test off')); ?>
    <?php foreach($rows as $name=>$detail): ?>
    <div class="line"><div><strong><?php echo esc_html($name); ?></strong><?php if($detail) echo '<p>'.esc_html($detail).'</p>'; ?></div>
    <b class="<?php echo $detail?'warn':'ok'; ?>"><?php echo $detail?'Review':'Passed'; ?></b></div>
    <?php endforeach; ?>
    <p>Checks stop before payment. A passing scan cannot confirm a successful purchase.</p>
    <?php if($issues && function_exists('wp_ai_client_prompt')){
        form_start(); echo '<button name="task" value="review">Explain with AI</button><p>Sends warning labels and messages to the AI provider configured in WordPress. Provider fees and privacy terms apply.</p></form>';
        if(($ai['time']??0)===$last['time']) echo '<h3>AI suggestions · verify before acting</h3>'.nl2br(esc_html($ai['text']));
    } ?>
    </section>
    <section><h2>Scan history</h2>
    <?php if(!$history) echo 'Your last 60 scans will appear here.';
    foreach($history as $run){
        $bad=array_filter($run['rows']);
        echo '<details><summary>'.esc_html(wp_date('d M · H:i',$run['time']).' — '.($bad?implode(', ',array_keys($bad)):'Passed')).'</summary>';
        echo '<p>'.esc_html($run['id']?'Product #'.$run['id']:'Cart test off').'</p>';
        foreach($run['rows'] as $label=>$info) echo '<p>'.esc_html($label.' — '.($info?:'Passed')).'</p>';
        echo '</details>';
    } ?></section></main>
    <aside><section><h2>Monitoring</h2>
    <?php form_start(); ?>
    <label><input type="checkbox" name="active" <?php checked($cfg['active'],1); ?>> Run hourly with WP-Cron</label>
    <p><?php echo esc_html($next?'Next due '.wp_date('j M · H:i T',$next):'Manual checks only'); ?></p>
    <label>Alert email<input required type="email" name="email" value="<?php echo esc_attr($cfg['email']); ?>"></label>
    <label>Failed orders in one hour<input type="number" min="1" max="100" required name="threshold" value="<?php echo (int)$cfg['threshold']; ?>"></label>
    <label>Hours without paid orders<input type="number" min="0" max="720" required name="quiet" value="<?php echo (int)$cfg['quiet']; ?>"></label>
    <p>Use 0 to disable sales inactivity alerts.</p>
    <label>Simple product ID<input required type="number" min="0" name="product" value="<?php echo (int)$cfg['product']; ?>"></label>
    <p>Use 0 to skip the guest cart test. A real guest session may trigger analytics or abandoned-cart plugins.</p>
    <button name="task" value="save">Save settings</button></form>
    <?php form_start(); ?><button name="task" value="mail" class="test">Send test to saved address</button></form>
    <p><?php echo esc_html(get_option('tssc_mail','No email attempted')); ?></p>
    </section></aside></div></div>
    <?php
}
