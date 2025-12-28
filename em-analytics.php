<?php
/**
 * Plugin Name: EM Analytics
 * Plugin URI: https://github.com/iamthearsh/EM-Analytics
 * Description: Privacy-first, cookie-free analytics for WordPress. GDPR compliant, lightweight, and self-hosted.
 * Version: 1.0.0
 * Author: Emrys
 * Author URI: https://github.com/iamthearsh
 * License: GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: em-analytics
 */

if (!defined('ABSPATH')) {
    exit;
}

define('EM_ANALYTICS_VERSION', '1.0.0');
define('EM_ANALYTICS_PATH', plugin_dir_path(__FILE__));
define('EM_ANALYTICS_URL', plugin_dir_url(__FILE__));

class EM_Analytics {
    
    private static $instance = null;
    private static $table_name;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        global $wpdb;
        self::$table_name = $wpdb->prefix . 'em_analytics';
        
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_tracking_script'));
        add_action('wp_ajax_em_analytics_track', array($this, 'track_pageview'));
        add_action('wp_ajax_nopriv_em_analytics_track', array($this, 'track_pageview'));
        add_action('wp_dashboard_setup', array($this, 'add_dashboard_widget'));
    }
    
    public function enqueue_tracking_script() {
        if (is_user_logged_in() && !get_option('em_analytics_track_admins', 0)) {
            return;
        }
        
        wp_enqueue_script(
            'em-analytics-tracker',
            EM_ANALYTICS_URL . 'assets/js/tracker.js',
            array(),
            EM_ANALYTICS_VERSION,
            true
        );
        
        wp_localize_script('em-analytics-tracker', 'emAnalytics', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('em_analytics_track')
        ));
    }
    
    public function track_pageview() {
        check_ajax_referer('em_analytics_track', 'nonce');
        
        global $wpdb;
        
        $data = array(
            'page_url' => sanitize_text_field($_POST['url'] ?? '/'),
            'page_title' => sanitize_text_field($_POST['title'] ?? ''),
            'referrer' => sanitize_text_field($_POST['referrer'] ?? ''),
            'user_agent' => sanitize_text_field($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'screen_width' => absint($_POST['screen_width'] ?? 0),
            'country' => '', // Can be extended with GeoIP
            'created_at' => current_time('mysql')
        );
        
        // Parse user agent for device/browser
        $data['device'] = $this->detect_device($data['user_agent']);
        $data['browser'] = $this->detect_browser($data['user_agent']);
        
        $wpdb->insert(self::$table_name, $data);
        
        wp_send_json_success();
    }
    
    private function detect_device($ua) {
        if (preg_match('/mobile|android|iphone|ipad|ipod/i', $ua)) {
            return preg_match('/ipad|tablet/i', $ua) ? 'Tablet' : 'Mobile';
        }
        return 'Desktop';
    }
    
    private function detect_browser($ua) {
        if (preg_match('/Firefox/i', $ua)) return 'Firefox';
        if (preg_match('/Chrome/i', $ua)) return 'Chrome';
        if (preg_match('/Safari/i', $ua)) return 'Safari';
        if (preg_match('/Edge/i', $ua)) return 'Edge';
        if (preg_match('/MSIE|Trident/i', $ua)) return 'IE';
        return 'Other';
    }
    
    public function enqueue_admin_assets($hook) {
        if ($hook !== 'toplevel_page_em-analytics') {
            return;
        }
        
        wp_enqueue_style('em-analytics-admin', EM_ANALYTICS_URL . 'assets/css/admin.css', array(), EM_ANALYTICS_VERSION);
        wp_enqueue_script('em-analytics-chart', 'https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js', array(), '4.4.0', true);
        wp_enqueue_script('em-analytics-admin', EM_ANALYTICS_URL . 'assets/js/admin.js', array('em-analytics-chart'), EM_ANALYTICS_VERSION, true);
        
        wp_localize_script('em-analytics-admin', 'emAnalyticsData', $this->get_dashboard_data());
    }
    
    public function add_admin_menu() {
        add_menu_page(
            __('EM Analytics', 'em-analytics'),
            __('EM Analytics', 'em-analytics'),
            'manage_options',
            'em-analytics',
            array($this, 'render_dashboard'),
            'dashicons-chart-bar',
            30
        );
    }
    
    public function add_dashboard_widget() {
        wp_add_dashboard_widget(
            'em_analytics_widget',
            '📊 EM Analytics - Quick Stats',
            array($this, 'render_dashboard_widget')
        );
    }
    
    public function render_dashboard_widget() {
        $stats = $this->get_quick_stats();
        ?>
        <div class="em-widget">
            <div class="em-widget-stats">
                <div class="em-stat">
                    <span class="em-stat-number"><?php echo number_format($stats['today']); ?></span>
                    <span class="em-stat-label">Today</span>
                </div>
                <div class="em-stat">
                    <span class="em-stat-number"><?php echo number_format($stats['week']); ?></span>
                    <span class="em-stat-label">This Week</span>
                </div>
                <div class="em-stat">
                    <span class="em-stat-number"><?php echo number_format($stats['month']); ?></span>
                    <span class="em-stat-label">This Month</span>
                </div>
            </div>
            <p><a href="<?php echo admin_url('admin.php?page=em-analytics'); ?>">View full analytics →</a></p>
        </div>
        <style>
            .em-widget-stats { display: flex; gap: 20px; margin-bottom: 15px; }
            .em-stat { text-align: center; flex: 1; }
            .em-stat-number { display: block; font-size: 28px; font-weight: 700; color: #667eea; }
            .em-stat-label { font-size: 12px; color: #666; }
        </style>
        <?php
    }
    
    private function get_quick_stats() {
        global $wpdb;
        
        return array(
            'today' => (int) $wpdb->get_var("SELECT COUNT(*) FROM " . self::$table_name . " WHERE DATE(created_at) = CURDATE()"),
            'week' => (int) $wpdb->get_var("SELECT COUNT(*) FROM " . self::$table_name . " WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"),
            'month' => (int) $wpdb->get_var("SELECT COUNT(*) FROM " . self::$table_name . " WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")
        );
    }
    
    private function get_dashboard_data() {
        global $wpdb;
        
        // Last 7 days pageviews
        $daily = $wpdb->get_results("
            SELECT DATE(created_at) as date, COUNT(*) as views 
            FROM " . self::$table_name . " 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            GROUP BY DATE(created_at)
            ORDER BY date ASC
        ", ARRAY_A);
        
        // Top pages
        $pages = $wpdb->get_results("
            SELECT page_url, page_title, COUNT(*) as views 
            FROM " . self::$table_name . " 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY page_url
            ORDER BY views DESC
            LIMIT 10
        ", ARRAY_A);
        
        // Top referrers
        $referrers = $wpdb->get_results("
            SELECT referrer, COUNT(*) as views 
            FROM " . self::$table_name . " 
            WHERE referrer != '' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY referrer
            ORDER BY views DESC
            LIMIT 10
        ", ARRAY_A);
        
        // Devices
        $devices = $wpdb->get_results("
            SELECT device, COUNT(*) as count 
            FROM " . self::$table_name . " 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY device
        ", ARRAY_A);
        
        // Browsers
        $browsers = $wpdb->get_results("
            SELECT browser, COUNT(*) as count 
            FROM " . self::$table_name . " 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY browser
            ORDER BY count DESC
        ", ARRAY_A);
        
        return array(
            'daily' => $daily,
            'pages' => $pages,
            'referrers' => $referrers,
            'devices' => $devices,
            'browsers' => $browsers,
            'stats' => $this->get_quick_stats()
        );
    }
    
    public function render_dashboard() {
        ?>
        <div class="wrap em-analytics-dashboard">
            <h1>📊 EM Analytics</h1>
            
            <div class="em-stats-row">
                <div class="em-stat-card">
                    <span class="em-stat-icon">👁️</span>
                    <span class="em-stat-value" id="stat-today">-</span>
                    <span class="em-stat-label">Today</span>
                </div>
                <div class="em-stat-card">
                    <span class="em-stat-icon">📅</span>
                    <span class="em-stat-value" id="stat-week">-</span>
                    <span class="em-stat-label">This Week</span>
                </div>
                <div class="em-stat-card">
                    <span class="em-stat-icon">📆</span>
                    <span class="em-stat-value" id="stat-month">-</span>
                    <span class="em-stat-label">This Month</span>
                </div>
            </div>
            
            <div class="em-charts-row">
                <div class="em-chart-card">
                    <h2>Pageviews (Last 7 Days)</h2>
                    <canvas id="chart-pageviews"></canvas>
                </div>
                <div class="em-chart-card em-half">
                    <h2>Devices</h2>
                    <canvas id="chart-devices"></canvas>
                </div>
            </div>
            
            <div class="em-tables-row">
                <div class="em-table-card">
                    <h2>Top Pages</h2>
                    <table id="table-pages">
                        <thead>
                            <tr><th>Page</th><th>Views</th></tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
                <div class="em-table-card">
                    <h2>Top Referrers</h2>
                    <table id="table-referrers">
                        <thead>
                            <tr><th>Source</th><th>Views</th></tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php
    }
}

// Activation - Create table
function em_analytics_activate() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'em_analytics';
    $charset_collate = $wpdb->get_charset_collate();
    
    $sql = "CREATE TABLE IF NOT EXISTS $table_name (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        page_url varchar(500) NOT NULL,
        page_title varchar(255) DEFAULT '',
        referrer varchar(500) DEFAULT '',
        user_agent varchar(500) DEFAULT '',
        device varchar(20) DEFAULT '',
        browser varchar(50) DEFAULT '',
        screen_width int(5) DEFAULT 0,
        country varchar(5) DEFAULT '',
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_created (created_at),
        KEY idx_page (page_url(100))
    ) $charset_collate;";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}
register_activation_hook(__FILE__, 'em_analytics_activate');

function em_analytics_init() {
    EM_Analytics::get_instance();
}
add_action('plugins_loaded', 'em_analytics_init');
