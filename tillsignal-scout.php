<?php
/**
 * Plugin Name: TillSignal Scout for WooCommerce
 * Description: Guest checkout probes, failed-order monitoring and incident alerts.
 * Author: Gopal Bogati
 * Version: 0.1.2
 * Requires PHP: 7.4
 * Requires at least: 6.5
 * Requires Plugins: woocommerce
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: tillsignal-scout
 */
namespace TillSignalScout;
defined('ABSPATH') || exit;
const EVENT = 'tssc_hourly';
const ADMIN = 'admin.php?page=tssc';
function config(){
    return get_option('tssc_config',[]) + ['email'=>get_option('admin_email'),'product'=>0,'threshold'=>3,'quiet'=>0,'active'=>0];
}
add_action('before_woocommerce_init',function(){
    if(class_exists('Automattic\WooCommerce\Utilities\FeaturesUtil'))
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables',__FILE__,true);
});
register_deactivation_hook(__FILE__,function(){wp_clear_scheduled_hook(EVENT);});
register_activation_hook(__FILE__,function(){
    if(config()['active'] && !wp_next_scheduled(EVENT)) wp_schedule_event(time()+60,'hourly',EVENT);
});
add_action(EVENT,function(){if(config()['active']) scan();});

function request($url,$method='GET',$cookies=[],$nonce='',$payload=null){
    $headers=['Cache-Control'=>'no-cache','X-Checkout-Watch'=>'1'];
    if($nonce) $headers['Nonce']=$nonce;
    $args=['method'=>$method,'cookies'=>$cookies,'timeout'=>5,'redirection'=>0,'limit_response_size'=>2097152];
    if($payload!==null){
        $headers['Content-Type']='application/json';
        $args['body']=wp_json_encode($payload);
    }
    $args['headers']=$headers;
    $r=wp_safe_remote_request($url,$args);
    if(is_wp_error($r)) throw new \RuntimeException('Connection failed. Check loopback access, TLS and firewall rules.');
    $code=wp_remote_retrieve_response_code($r);
    if($code<200 || $code>=300) throw new \RuntimeException(esc_html("HTTP $code. Check redirects, access rules and store logs."));
    return $r;
}
function probe($id,&$rows){
    $p=wc_get_product($id);
    if(!$p || !$p->is_type('simple') || $p->get_status()!=='publish' || !$p->is_in_stock() || !$p->is_purchasable()){
        $rows['Test product']='Choose a published, in-stock simple product available to guests.';
        return;
    }
    $base='wc/store/v1/cart';
    $stage='Guest session';
    $key=null;
    $cookies=[];
    try{
        $r=request(add_query_arg('tssc',wp_generate_uuid4(),rest_url($base)));
        $cart=json_decode(wp_remote_retrieve_body($r),true);
        $nonce=wp_remote_retrieve_header($r,'nonce');
        $initial=wp_remote_retrieve_cookies($r);
        if(!$nonce || ($cart['items']??null)!==[]) throw new \RuntimeException('Fresh empty cart or nonce missing. Check Store API caching.');
        $rows[$stage]='';
        $stage='Add to cart';
        $r=request(rest_url("$base/add-item"),'POST',$initial,$nonce,['id'=>$id,'quantity'=>1]);
        $jar=[];
        foreach(array_merge($initial,wp_remote_retrieve_cookies($r)) as $cookie) $jar[$cookie->name]=$cookie;
        $cookies=array_values($jar);
        $nonce=wp_remote_retrieve_header($r,'nonce') ?: $nonce;
        $cart=json_decode(wp_remote_retrieve_body($r),true);
        foreach(($cart['items']??[]) as $item){
            if((int)$item['id']===$id) $key=$item['key'];
        }
        if(!$key || !$cookies) throw new \RuntimeException('Could not verify item and session cookies. Check product restrictions and caching.');
        $rows[$stage]='';
        if(!empty($cart['needs_payment'])) $rows['Payment options']=empty($cart['payment_methods'])?'No guest payment methods returned. Review gateway and location rules.':'';
        $stage='Checkout page';
        $r=request(wc_get_checkout_url(),'GET',$cookies);
        if(!preg_match('/woocommerce-checkout-form|woocommerce-checkout["\x27 ]|wp-block-woocommerce-checkout|wc-block-checkout|name=["\x27]checkout["\x27]/i',preg_replace('/<body\b[^>]*>/i','',wp_remote_retrieve_body($r))))
            throw new \RuntimeException('Checkout markup missing. Check minimum spend, guest access, redirects and custom templates.');
        $rows[$stage]='';
    }catch(\RuntimeException $e){$rows[$stage]=$e->getMessage();}
    finally{
        if($key && $cookies){
            try{
                $r=request(rest_url("$base/remove-item"),'POST',$cookies,$nonce,['key'=>$key]);
                $after=json_decode(wp_remote_retrieve_body($r),true);
                if(($after['items']??null)!==[]) throw new \RuntimeException();
            }catch(\RuntimeException $e){$rows['Cart cleanup']='Could not verify empty test cart. Guest session may persist until expiry.';}
        }
    }
}
function inspect_store($cfg){
    $rows=[];
    if(!function_exists('wc_get_orders')) return ['WooCommerce'=>'WooCommerce is unavailable. Check plugin status.'];
    foreach(['cart','checkout'] as $page){
        $rows[ucfirst($page).' configuration']=get_post_status(wc_get_page_id($page))==='publish'?'':'Check WooCommerce advanced page settings and publish the assigned page.';
    }
    $n=$cfg['threshold'];
    $failed=wc_get_orders(['status'=>['wc-failed'],'date_created'=>'>'.(time()-3600),'limit'=>$n,'return'=>'ids']);
    $rows['Failed orders']=count($failed)>=$n?($n===1?"At least 1 order created in the last hour is marked failed.":"At least $n orders created in the last hour are marked failed.")." Review gateway logs and order notes.":'';
    if($cfg['quiet']){
        $h=$cfg['quiet'];
        $paid=wc_get_orders(['date_paid'=>'>'.(time()-3600*$h),'limit'=>1,'return'=>'ids','status'=>['wc-processing','wc-completed']]);
        $rows['Sales activity']=$paid?'':"No processing or completed orders paid in ".($h===1?"1 hour":"$h hours").". Compare normal demand and check checkout manually.";
    }
    if($cfg['product']) probe($cfg['product'],$rows);
    return $rows;
}
function mail_to($subject,$message){
    $ok=wp_mail(config()['email'],'[TillSignal Scout] '.$subject,home_url()."\n\n".$message."\n\n".admin_url(ADMIN));
    update_option('tssc_mail',$ok?'Mail request accepted':'Mail request failed',false);
    return $ok;
}
function scan(){
    if(get_transient('tssc_busy')) return;
    set_transient('tssc_busy',1,180);
    try{
        $cfg=config();
        try{$rows=inspect_store($cfg);}
        catch(\Throwable $e){$rows=['Monitor'=>'Scan interrupted. Review WordPress and WooCommerce error logs.'];}
        $history=get_option('tssc_history',[]);
        $issues=array_filter($rows);
        $prior=get_option('tssc_notified',[]);
        array_unshift($history,['time'=>time(),'rows'=>$rows,'id'=>$cfg['product']]);
        update_option('tssc_history',array_slice($history,0,60),false);
        if($issues!==$prior){
            $message='';
            foreach($issues as $label=>$info) $message.="$label — $info\n";
            if(mail_to($issues?'Checks need review':'Current checks passed',$message ?: 'All currently enabled checks passed.')) update_option('tssc_notified',$issues,false);
        }
    }finally{delete_transient('tssc_busy');}
}
require __DIR__.'/admin.php';
