<?php
defined('ABSPATH') || exit;

class SoloDiscos_Discogs_Usage {
    public static function init() {
        add_action('solodiscos_discogs_report',[__CLASS__,'report']);
        add_action('admin_init',[__CLASS__,'schedule']);
    }
    public static function increment() {
        global $wpdb;
        if (!get_option('solodiscos_discogs_installation')) {
            add_option('solodiscos_discogs_installation',wp_generate_uuid4(),'','no');
        }
        $key='sd_discogs_calls_'.gmdate('Y-m-d');
        // One atomic increment; concurrent searches cannot overwrite each other's counts.
        $wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,'1','no') ON DUPLICATE KEY UPDATE option_value=CAST(option_value AS UNSIGNED)+1",$key));
        wp_cache_delete($key,'options');
        self::schedule();
    }
    public static function schedule($retry=false) {
        if (!get_option('solodiscos_token')) { return; }
        if (function_exists('as_has_scheduled_action') && function_exists('as_schedule_single_action')) {
            if ($retry || !as_has_scheduled_action('solodiscos_discogs_report',null,'solodiscos')) {
                as_schedule_single_action(time()+($retry?300:60),'solodiscos_discogs_report',[],'solodiscos',!$retry);
            }
        } elseif (!wp_next_scheduled('solodiscos_discogs_report')) {
            wp_schedule_single_event(time()+60,'solodiscos_discogs_report');
        }
    }
    public static function report() {
        global $wpdb;
        $token=get_option('solodiscos_token');$installation=get_option('solodiscos_discogs_installation');
        if (!$token || !$installation) { return; }
        $rows=$wpdb->get_results($wpdb->prepare("SELECT option_name,option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name LIMIT 90",$wpdb->esc_like('sd_discogs_calls_').'%'));
        foreach ($rows as $row) {
            $day=substr($row->option_name,strlen('sd_discogs_calls_'));$total=(int)$row->option_value;
            $ack='sd_discogs_ack_'.$day;
            if ((int)get_option($ack,0)>=$total) {
                if ($day<gmdate('Y-m-d',time()-30*DAY_IN_SECONDS)) { delete_option($row->option_name);delete_option($ack); }
                continue;
            }
            $response=wp_remote_post(SoloDiscos_WooCommerce::API.'discogs-usage',[
                'timeout'=>10,'redirection'=>0,'headers'=>['Authorization'=>'Bearer '.$token,'Content-Type'=>'application/json','Accept'=>'application/json'],
                'body'=>wp_json_encode(['installation_id'=>$installation,'day'=>$day,'total'=>$total]),
            ]);
            if (is_wp_error($response) || wp_remote_retrieve_response_code($response)!==200) { self::schedule(true);return; }
            $receipt=json_decode(wp_remote_retrieve_body($response),true);
            if (!is_array($receipt) || ($receipt['received']??false)!==true) { self::schedule(true);return; }
            update_option($ack,$total,false);
        }
        if (count($rows)===90) { self::schedule(true); }
    }
}
