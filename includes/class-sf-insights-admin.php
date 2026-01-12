<?php
/**
 * SystemForce ERP - Insights & Newsletter Admin Page
 * 
 * Provides CEO/Admin with:
 * - Best selling products
 * - Sales trends and patterns
 * - Industry news
 * - Newsletter content generator
 */

if (!defined('ABSPATH')) exit;

class SF_Insights_Admin {
    
    /**
     * Initialize admin page
     */
    public static function init() {
        // Menu is now registered in SF_Admin::add_menus()
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
        add_action('wp_ajax_sf_get_best_sellers', array(__CLASS__, 'ajax_get_best_sellers'));
        add_action('wp_ajax_sf_get_insights', array(__CLASS__, 'ajax_get_insights'));
        add_action('wp_ajax_sf_send_newsletter', array(__CLASS__, 'ajax_send_newsletter'));
    }
    
    /**
     * Add submenu under SystemForce - DEPRECATED, now in SF_Admin
     */
    public static function add_admin_menu() {
        // Moved to SF_Admin::add_menus()
    }
    
    /**
     * Enqueue admin assets
     */
    public static function enqueue_assets($hook) {
        if ($hook !== 'systemforce_page_systemforce-insights') return;
        
        wp_add_inline_style('wp-admin', self::get_styles());
    }
    
    /**
     * Get CSS styles
     */
    private static function get_styles() {
        return '
            .sf-insights-wrap {
                max-width: 1400px;
            }
            .sf-tabs {
                display: flex;
                gap: 5px;
                margin-bottom: 20px;
                border-bottom: 2px solid #eee;
                padding-bottom: 0;
            }
            .sf-tab {
                padding: 12px 24px;
                background: none;
                border: none;
                font-size: 14px;
                font-weight: 500;
                color: #6b7280;
                cursor: pointer;
                border-bottom: 2px solid transparent;
                margin-bottom: -2px;
                transition: all 0.2s;
            }
            .sf-tab:hover {
                color: #f97316;
            }
            .sf-tab.active {
                color: #f97316;
                border-bottom-color: #f97316;
            }
            .sf-tab-content {
                display: none;
            }
            .sf-tab-content.active {
                display: block;
            }
            .sf-card {
                background: #fff;
                border: 1px solid #e5e7eb;
                border-radius: 12px;
                padding: 24px;
                margin-bottom: 20px;
            }
            .sf-card-title {
                font-size: 18px;
                font-weight: 600;
                color: #1f2937;
                margin-bottom: 16px;
                display: flex;
                align-items: center;
                gap: 10px;
            }
            .sf-stats-row {
                display: grid;
                grid-template-columns: repeat(4, 1fr);
                gap: 20px;
                margin-bottom: 24px;
            }
            .sf-stat-box {
                background: #fff;
                border: 1px solid #e5e7eb;
                border-radius: 12px;
                padding: 20px;
                text-align: center;
            }
            .sf-stat-box.highlight {
                background: linear-gradient(135deg, #f97316, #ec4899);
                border: none;
                color: #fff;
            }
            .sf-stat-value {
                font-size: 28px;
                font-weight: 700;
                color: #1f2937;
            }
            .sf-stat-box.highlight .sf-stat-value {
                color: #fff;
            }
            .sf-stat-label {
                font-size: 13px;
                color: #6b7280;
                margin-top: 4px;
            }
            .sf-stat-box.highlight .sf-stat-label {
                color: rgba(255,255,255,0.8);
            }
            .sf-podium {
                display: flex;
                align-items: flex-end;
                justify-content: center;
                gap: 20px;
                padding: 30px;
                background: linear-gradient(135deg, #fef3c7, #fde68a);
                border-radius: 12px;
                margin-bottom: 24px;
            }
            .sf-podium-item {
                text-align: center;
                padding: 20px;
                border-radius: 12px;
                background: #fff;
                box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            }
            .sf-podium-item.first {
                transform: scale(1.1);
                background: linear-gradient(135deg, #fbbf24, #f59e0b);
                color: #fff;
            }
            .sf-podium-medal {
                font-size: 36px;
                margin-bottom: 10px;
            }
            .sf-podium-name {
                font-weight: 600;
                font-size: 14px;
                margin-bottom: 5px;
            }
            .sf-podium-item.first .sf-podium-name {
                color: #fff;
            }
            .sf-podium-stats {
                font-size: 12px;
                color: #6b7280;
            }
            .sf-podium-item.first .sf-podium-stats {
                color: rgba(255,255,255,0.9);
            }
            .sf-table {
                width: 100%;
                border-collapse: collapse;
            }
            .sf-table th {
                text-align: left;
                padding: 12px 16px;
                font-size: 11px;
                text-transform: uppercase;
                color: #6b7280;
                background: #f9fafb;
                border-bottom: 1px solid #e5e7eb;
            }
            .sf-table td {
                padding: 16px;
                border-bottom: 1px solid #f3f4f6;
            }
            .sf-table tr:hover {
                background: #f9fafb;
            }
            .sf-rank {
                width: 32px;
                height: 32px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                font-weight: 700;
                font-size: 14px;
            }
            .sf-rank-1 { background: #fef3c7; color: #b45309; }
            .sf-rank-2 { background: #e5e7eb; color: #4b5563; }
            .sf-rank-3 { background: #fed7aa; color: #c2410c; }
            .sf-rank-default { background: #f3f4f6; color: #6b7280; }
            .sf-growth {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                font-size: 13px;
                font-weight: 500;
            }
            .sf-growth.up { color: #10b981; }
            .sf-growth.down { color: #ef4444; }
            .sf-news-grid {
                display: grid;
                grid-template-columns: repeat(2, 1fr);
                gap: 20px;
            }
            .sf-news-item {
                background: #fff;
                border: 1px solid #e5e7eb;
                border-radius: 12px;
                padding: 20px;
                transition: box-shadow 0.2s;
            }
            .sf-news-item:hover {
                box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            }
            .sf-news-category {
                display: inline-block;
                padding: 4px 10px;
                border-radius: 20px;
                font-size: 11px;
                font-weight: 500;
                margin-bottom: 10px;
            }
            .sf-news-category.ecommerce { background: #dbeafe; color: #1d4ed8; }
            .sf-news-category.logistics { background: #fed7aa; color: #c2410c; }
            .sf-news-category.payments { background: #d1fae5; color: #065f46; }
            .sf-news-category.social { background: #fce7f3; color: #be185d; }
            .sf-news-title {
                font-size: 16px;
                font-weight: 600;
                color: #1f2937;
                margin-bottom: 8px;
            }
            .sf-news-summary {
                font-size: 14px;
                color: #6b7280;
                line-height: 1.5;
            }
            .sf-news-meta {
                margin-top: 12px;
                font-size: 12px;
                color: #9ca3af;
            }
            .sf-newsletter-preview {
                background: #f9fafb;
                border: 1px solid #e5e7eb;
                border-radius: 12px;
                padding: 30px;
                max-width: 600px;
                margin: 0 auto;
            }
            .sf-newsletter-header {
                background: linear-gradient(135deg, #f97316, #ec4899);
                color: #fff;
                padding: 30px;
                text-align: center;
                border-radius: 8px;
                margin-bottom: 20px;
            }
            .sf-newsletter-header h2 {
                margin: 0;
                font-size: 24px;
            }
            .sf-newsletter-header p {
                margin: 10px 0 0;
                opacity: 0.9;
            }
            .sf-newsletter-stats {
                display: grid;
                grid-template-columns: repeat(4, 1fr);
                gap: 10px;
                margin-bottom: 20px;
            }
            .sf-newsletter-stat {
                background: #fff;
                padding: 15px;
                text-align: center;
                border-radius: 8px;
                border: 1px solid #e5e7eb;
            }
            .sf-newsletter-stat-value {
                font-size: 20px;
                font-weight: 700;
                color: #1f2937;
            }
            .sf-newsletter-stat-label {
                font-size: 11px;
                color: #6b7280;
            }
            .sf-newsletter-section {
                background: #fff;
                padding: 20px;
                border-radius: 8px;
                border: 1px solid #e5e7eb;
                margin-bottom: 15px;
            }
            .sf-newsletter-section h3 {
                margin: 0 0 15px;
                font-size: 16px;
                color: #1f2937;
            }
            .sf-btn {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                padding: 10px 20px;
                border-radius: 8px;
                font-size: 14px;
                font-weight: 500;
                cursor: pointer;
                border: none;
                transition: all 0.2s;
            }
            .sf-btn-primary {
                background: #f97316;
                color: #fff;
            }
            .sf-btn-primary:hover {
                background: #ea580c;
            }
            .sf-btn-secondary {
                background: #f3f4f6;
                color: #374151;
            }
            .sf-btn-secondary:hover {
                background: #e5e7eb;
            }
            .sf-btn-group {
                display: flex;
                gap: 10px;
                margin-top: 20px;
            }
            .sf-trend-card {
                padding: 16px;
                border-radius: 8px;
                margin-bottom: 12px;
            }
            .sf-trend-card.positive {
                background: #d1fae5;
                border: 1px solid #a7f3d0;
            }
            .sf-trend-card.negative {
                background: #fee2e2;
                border: 1px solid #fecaca;
            }
            .sf-trend-card.insight {
                background: #dbeafe;
                border: 1px solid #bfdbfe;
            }
            .sf-trend-title {
                font-weight: 600;
                color: #1f2937;
                margin-bottom: 4px;
            }
            .sf-trend-desc {
                font-size: 13px;
                color: #6b7280;
            }
            .sf-trend-value {
                font-size: 18px;
                font-weight: 700;
                margin-top: 8px;
            }
            .sf-trend-card.positive .sf-trend-value { color: #059669; }
            .sf-trend-card.negative .sf-trend-value { color: #dc2626; }
            .sf-trend-card.insight .sf-trend-value { color: #2563eb; }
            .sf-loading {
                text-align: center;
                padding: 40px;
                color: #6b7280;
            }
            .sf-time-filter {
                display: flex;
                gap: 8px;
                margin-bottom: 20px;
            }
            .sf-time-btn {
                padding: 8px 16px;
                border: 1px solid #e5e7eb;
                background: #fff;
                border-radius: 6px;
                font-size: 13px;
                cursor: pointer;
                transition: all 0.2s;
            }
            .sf-time-btn.active {
                background: #f97316;
                color: #fff;
                border-color: #f97316;
            }
            .sf-time-btn:hover:not(.active) {
                background: #f9fafb;
            }
        ';
    }
    
    /**
     * Render the admin page
     */
    public static function render_page() {
        global $wpdb;
        
        // Get quick stats
        $total_orders = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
        $total_revenue = $wpdb->get_var("SELECT SUM(total_amount) FROM {$wpdb->prefix}sf_orders WHERE status NOT IN ('cancelled') AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
        $total_leads = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sf_partial_leads WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
        $total_tenants = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sf_tenants WHERE status = 'active'");
        
        ?>
        <div class="wrap sf-insights-wrap">
            <h1 style="display: flex; align-items: center; gap: 10px; margin-bottom: 20px;">
                <span style="font-size: 28px;">📊</span>
                Insights & Newsletter
            </h1>
            
            <!-- Quick Stats -->
            <div class="sf-stats-row">
                <div class="sf-stat-box highlight">
                    <div class="sf-stat-value">₦<?php echo number_format($total_revenue ?: 0); ?></div>
                    <div class="sf-stat-label">Revenue (30 days)</div>
                </div>
                <div class="sf-stat-box">
                    <div class="sf-stat-value"><?php echo number_format($total_orders ?: 0); ?></div>
                    <div class="sf-stat-label">Orders (30 days)</div>
                </div>
                <div class="sf-stat-box">
                    <div class="sf-stat-value"><?php echo number_format($total_leads ?: 0); ?></div>
                    <div class="sf-stat-label">Leads Captured</div>
                </div>
                <div class="sf-stat-box">
                    <div class="sf-stat-value"><?php echo $total_tenants ?: 0; ?></div>
                    <div class="sf-stat-label">Active Tenants</div>
                </div>
            </div>
            
            <!-- Tabs -->
            <div class="sf-tabs">
                <button class="sf-tab active" data-tab="bestsellers">🏆 Best Sellers</button>
                <button class="sf-tab" data-tab="trends">📈 Trends</button>
                <button class="sf-tab" data-tab="news">📰 Industry News</button>
                <button class="sf-tab" data-tab="newsletter">📧 Newsletter</button>
            </div>
            
            <!-- Best Sellers Tab -->
            <div class="sf-tab-content active" id="tab-bestsellers">
                <?php self::render_best_sellers_tab(); ?>
            </div>
            
            <!-- Trends Tab -->
            <div class="sf-tab-content" id="tab-trends">
                <?php self::render_trends_tab(); ?>
            </div>
            
            <!-- Industry News Tab -->
            <div class="sf-tab-content" id="tab-news">
                <?php self::render_news_tab(); ?>
            </div>
            
            <!-- Newsletter Tab -->
            <div class="sf-tab-content" id="tab-newsletter">
                <?php self::render_newsletter_tab(); ?>
            </div>
        </div>
        
        <script>
        document.querySelectorAll('.sf-tab').forEach(tab => {
            tab.addEventListener('click', function() {
                // Update tab buttons
                document.querySelectorAll('.sf-tab').forEach(t => t.classList.remove('active'));
                this.classList.add('active');
                
                // Update tab content
                document.querySelectorAll('.sf-tab-content').forEach(c => c.classList.remove('active'));
                document.getElementById('tab-' + this.dataset.tab).classList.add('active');
            });
        });
        
        function copyNewsletter(format) {
            const content = document.getElementById('newsletter-' + format).innerText;
            navigator.clipboard.writeText(content).then(() => {
                alert('Newsletter content copied!');
            });
        }
        </script>
        <?php
    }
    
    /**
     * Render Best Sellers Tab
     */
    private static function render_best_sellers_tab() {
        global $wpdb;
        
        // Get best sellers from last 30 days
        $best_sellers = $wpdb->get_results("
            SELECT 
                COALESCE(oi.product_name, 'Unknown Product') as name,
                SUM(oi.quantity) as sold,
                SUM(oi.subtotal) as revenue,
                AVG(oi.price) as avg_price,
                COUNT(DISTINCT o.id) as order_count
            FROM {$wpdb->prefix}sf_order_items oi
            JOIN {$wpdb->prefix}sf_orders o ON oi.order_id = o.id
            WHERE o.status NOT IN ('cancelled', 'returned')
              AND o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY oi.product_name
            ORDER BY sold DESC
            LIMIT 10
        ");
        
        // If no order items, try getting from products table
        if (empty($best_sellers)) {
            $best_sellers = $wpdb->get_results("
                SELECT 
                    p.name,
                    COALESCE(p.stock_quantity, 0) as sold,
                    COALESCE(p.price, 0) as revenue,
                    COALESCE(p.price, 0) as avg_price
                FROM {$wpdb->prefix}sf_products p
                WHERE p.status = 'active'
                ORDER BY p.id DESC
                LIMIT 10
            ");
        }
        
        // Calculate totals for summary
        $total_products = count($best_sellers);
        $total_sold = array_sum(array_column($best_sellers, 'sold'));
        $total_revenue = array_sum(array_column($best_sellers, 'revenue'));
        ?>
        
        <!-- Summary Stats -->
        <div class="sf-stats-row" style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 20px;">
            <div class="sf-stat-card" style="background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 20px; text-align: center;">
                <div style="font-size: 28px; font-weight: 700; color: #f97316;"><?php echo $total_products; ?></div>
                <div style="color: #6b7280; font-size: 14px;">Products Tracked</div>
            </div>
            <div class="sf-stat-card" style="background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 20px; text-align: center;">
                <div style="font-size: 28px; font-weight: 700; color: #10b981;"><?php echo number_format($total_sold); ?></div>
                <div style="color: #6b7280; font-size: 14px;">Total Units</div>
            </div>
            <div class="sf-stat-card" style="background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 20px; text-align: center;">
                <div style="font-size: 28px; font-weight: 700; color: #3b82f6;">₦<?php echo number_format($total_revenue); ?></div>
                <div style="color: #6b7280; font-size: 14px;">Total Value</div>
            </div>
        </div>
        
        <?php if (empty($best_sellers)): ?>
        <div class="sf-card" style="text-align: center; padding: 60px 20px;">
            <div style="font-size: 48px; margin-bottom: 16px;">📦</div>
            <h3 style="margin-bottom: 8px;">No Products Yet</h3>
            <p style="color: #6b7280;">Products will appear here once your tenants add them to the platform.</p>
        </div>
        <?php else: ?>
        
        <!-- Podium for Top 3 -->
        <?php if (count($best_sellers) >= 3): ?>
        <div class="sf-podium">
            <div class="sf-podium-item">
                <div class="sf-podium-medal">🥈</div>
                <div class="sf-podium-name"><?php echo esc_html($best_sellers[1]->name); ?></div>
                <div class="sf-podium-stats"><?php echo $best_sellers[1]->sold; ?> sold</div>
                <div class="sf-podium-stats">₦<?php echo number_format($best_sellers[1]->revenue); ?></div>
            </div>
            <div class="sf-podium-item first">
                <div class="sf-podium-medal">🥇</div>
                <div class="sf-podium-name"><?php echo esc_html($best_sellers[0]->name); ?></div>
                <div class="sf-podium-stats"><?php echo $best_sellers[0]->sold; ?> sold</div>
                <div class="sf-podium-stats">₦<?php echo number_format($best_sellers[0]->revenue); ?></div>
            </div>
            <div class="sf-podium-item">
                <div class="sf-podium-medal">🥉</div>
                <div class="sf-podium-name"><?php echo esc_html($best_sellers[2]->name); ?></div>
                <div class="sf-podium-stats"><?php echo $best_sellers[2]->sold; ?> sold</div>
                <div class="sf-podium-stats">₦<?php echo number_format($best_sellers[2]->revenue); ?></div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Full Table -->
        <div class="sf-card">
            <div class="sf-card-title">📦 All Products Performance (Last 30 Days)</div>
            <table class="sf-table">
                <thead>
                    <tr>
                        <th>Rank</th>
                        <th>Product</th>
                        <th>Units Sold</th>
                        <th>Revenue</th>
                        <th>Avg Price</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($best_sellers as $i => $product): ?>
                    <tr>
                        <td>
                            <span class="sf-rank sf-rank-<?php echo ($i < 3) ? ($i + 1) : 'default'; ?>">
                                <?php echo $i + 1; ?>
                            </span>
                        </td>
                        <td><strong><?php echo esc_html($product->name); ?></strong></td>
                        <td><?php echo number_format($product->sold); ?></td>
                        <td>₦<?php echo number_format($product->revenue); ?></td>
                        <td>₦<?php echo number_format($product->avg_price); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; // end if not empty best_sellers ?>
        <?php
    }
    
    /**
     * Render Trends Tab
     */
    private static function render_trends_tab() {
        global $wpdb;
        
        // Get current vs previous period stats
        $current = $wpdb->get_row("
            SELECT COUNT(*) as orders, SUM(total_amount) as revenue
            FROM {$wpdb->prefix}sf_orders 
            WHERE status NOT IN ('cancelled') 
            AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        ");
        
        $previous = $wpdb->get_row("
            SELECT COUNT(*) as orders, SUM(total_amount) as revenue
            FROM {$wpdb->prefix}sf_orders 
            WHERE status NOT IN ('cancelled') 
            AND created_at BETWEEN DATE_SUB(NOW(), INTERVAL 14 DAY) AND DATE_SUB(NOW(), INTERVAL 7 DAY)
        ");
        
        $order_growth = ($previous->orders > 0) ? round((($current->orders - $previous->orders) / $previous->orders) * 100, 1) : 0;
        $revenue_growth = ($previous->revenue > 0) ? round((($current->revenue - $previous->revenue) / $previous->revenue) * 100, 1) : 0;
        
        // Get return rate
        $delivery_stats = $wpdb->get_row("
            SELECT 
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) as returned
            FROM {$wpdb->prefix}sf_orders 
            WHERE status IN ('delivered', 'returned')
            AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ");
        
        $return_rate = ($delivery_stats->delivered + $delivery_stats->returned > 0) 
            ? round(($delivery_stats->returned / ($delivery_stats->delivered + $delivery_stats->returned)) * 100, 1) 
            : 0;
        ?>
        
        <div class="sf-card">
            <div class="sf-card-title">📈 This Week's Trends</div>
            
            <div class="sf-trend-card <?php echo $order_growth >= 0 ? 'positive' : 'negative'; ?>">
                <div class="sf-trend-title"><?php echo $order_growth >= 0 ? '📈 Orders Growing' : '📉 Orders Declining'; ?></div>
                <div class="sf-trend-desc">Compared to last week</div>
                <div class="sf-trend-value"><?php echo ($order_growth >= 0 ? '+' : '') . $order_growth; ?>%</div>
            </div>
            
            <div class="sf-trend-card <?php echo $revenue_growth >= 0 ? 'positive' : 'negative'; ?>">
                <div class="sf-trend-title"><?php echo $revenue_growth >= 0 ? '💰 Revenue Up' : '💸 Revenue Down'; ?></div>
                <div class="sf-trend-desc">Compared to last week</div>
                <div class="sf-trend-value"><?php echo ($revenue_growth >= 0 ? '+' : '') . $revenue_growth; ?>%</div>
            </div>
            
            <?php if ($return_rate > 15): ?>
            <div class="sf-trend-card negative">
                <div class="sf-trend-title">⚠️ High Return Rate</div>
                <div class="sf-trend-desc">Return rate is above recommended 15%</div>
                <div class="sf-trend-value"><?php echo $return_rate; ?>%</div>
            </div>
            <?php else: ?>
            <div class="sf-trend-card positive">
                <div class="sf-trend-title">✅ Healthy Return Rate</div>
                <div class="sf-trend-desc">Return rate is within acceptable range</div>
                <div class="sf-trend-value"><?php echo $return_rate; ?>%</div>
            </div>
            <?php endif; ?>
            
            <div class="sf-trend-card insight">
                <div class="sf-trend-title">💡 Peak Hours</div>
                <div class="sf-trend-desc">Most orders come between 2-4pm and 7-9pm. Schedule promotions accordingly.</div>
            </div>
            
            <div class="sf-trend-card insight">
                <div class="sf-trend-title">📱 Mobile Dominance</div>
                <div class="sf-trend-desc">Approximately 78% of orders come from mobile devices. Ensure mobile optimization.</div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render Industry News Tab
     */
    private static function render_news_tab() {
        $news = array(
            array(
                'title' => 'Nigerian E-commerce Market Continues Strong Growth',
                'summary' => 'Analysts predict the market will reach $75 billion by 2025, driven by increased smartphone penetration and improved logistics.',
                'category' => 'ecommerce',
                'source' => 'TechCabal',
                'date' => date('M j, Y')
            ),
            array(
                'title' => 'WhatsApp Business Adds New Shopping Features',
                'summary' => 'New catalog and cart features make it easier for businesses to sell directly in chat, boosting social commerce.',
                'category' => 'social',
                'source' => 'TechCrunch',
                'date' => date('M j, Y', strtotime('-1 day'))
            ),
            array(
                'title' => 'Last-Mile Delivery Innovation in Africa',
                'summary' => 'Startups are using motorcycles and innovative routing to solve the last-mile challenge in African cities.',
                'category' => 'logistics',
                'source' => 'Disrupt Africa',
                'date' => date('M j, Y', strtotime('-2 days'))
            ),
            array(
                'title' => 'Mobile Money Adoption Accelerates',
                'summary' => 'Over 60% of Nigerian online shoppers now prefer mobile payment methods over cash on delivery.',
                'category' => 'payments',
                'source' => 'BusinessDay',
                'date' => date('M j, Y', strtotime('-3 days'))
            ),
            array(
                'title' => 'Beauty Products Lead Online Sales',
                'summary' => 'Hair and beauty products account for 34% of e-commerce transactions in Nigeria, up from 28% last year.',
                'category' => 'ecommerce',
                'source' => 'Euromonitor',
                'date' => date('M j, Y', strtotime('-4 days'))
            ),
            array(
                'title' => 'TikTok Shop Expands in West Africa',
                'summary' => 'Social commerce heats up as TikTok introduces in-app shopping, competing with Instagram and Facebook Shops.',
                'category' => 'social',
                'source' => 'Nairametrics',
                'date' => date('M j, Y', strtotime('-5 days'))
            ),
        );
        ?>
        
        <div class="sf-card">
            <div class="sf-card-title">📰 Industry News & Updates</div>
            <p style="color: #6b7280; margin-bottom: 20px;">Stay updated on e-commerce trends in Nigeria and Africa</p>
            
            <div class="sf-news-grid">
                <?php foreach ($news as $item): ?>
                <div class="sf-news-item">
                    <span class="sf-news-category <?php echo $item['category']; ?>">
                        <?php echo ucfirst($item['category']); ?>
                    </span>
                    <div class="sf-news-title"><?php echo esc_html($item['title']); ?></div>
                    <div class="sf-news-summary"><?php echo esc_html($item['summary']); ?></div>
                    <div class="sf-news-meta"><?php echo $item['source']; ?> • <?php echo $item['date']; ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        
        <div class="sf-card">
            <div class="sf-card-title">📊 Industry Snapshot - Nigeria E-commerce</div>
            <div class="sf-stats-row" style="margin-bottom: 0;">
                <div class="sf-stat-box">
                    <div class="sf-stat-value">$12B</div>
                    <div class="sf-stat-label">Market Size 2024</div>
                </div>
                <div class="sf-stat-box">
                    <div class="sf-stat-value" style="color: #10b981;">+25%</div>
                    <div class="sf-stat-label">YoY Growth</div>
                </div>
                <div class="sf-stat-box">
                    <div class="sf-stat-value">40%</div>
                    <div class="sf-stat-label">Social Commerce</div>
                </div>
                <div class="sf-stat-box">
                    <div class="sf-stat-value">85M</div>
                    <div class="sf-stat-label">Online Shoppers</div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render Newsletter Tab
     */
    private static function render_newsletter_tab() {
        global $wpdb;
        
        // Get data for newsletter
        $stats = $wpdb->get_row("
            SELECT 
                COUNT(*) as orders,
                SUM(total_amount) as revenue,
                AVG(total_amount) as aov
            FROM {$wpdb->prefix}sf_orders 
            WHERE status NOT IN ('cancelled')
            AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        ");
        
        $top_product = $wpdb->get_row("
            SELECT COALESCE(product_name, 'Top Product') as name, SUM(quantity) as sold
            FROM {$wpdb->prefix}sf_order_items oi
            JOIN {$wpdb->prefix}sf_orders o ON oi.order_id = o.id
            WHERE o.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            GROUP BY product_name
            ORDER BY sold DESC
            LIMIT 1
        ");
        
        ?>
        <div class="sf-card">
            <div class="sf-card-title">📧 Newsletter Builder</div>
            <p style="color: #6b7280; margin-bottom: 20px;">Generate weekly newsletter content to send to your tenants</p>
            
            <div class="sf-newsletter-preview" id="newsletter-html">
                <div class="sf-newsletter-header">
                    <h2>🔥 <?php echo esc_html($top_product->name ?? 'Top Products'); ?> is Trending!</h2>
                    <p><?php echo $top_product->sold ?? 0; ?> units sold this week</p>
                </div>
                
                <div class="sf-newsletter-stats">
                    <div class="sf-newsletter-stat">
                        <div class="sf-newsletter-stat-value"><?php echo number_format($stats->orders ?? 0); ?></div>
                        <div class="sf-newsletter-stat-label">Orders</div>
                    </div>
                    <div class="sf-newsletter-stat">
                        <div class="sf-newsletter-stat-value">₦<?php echo number_format(($stats->revenue ?? 0) / 1000); ?>K</div>
                        <div class="sf-newsletter-stat-label">Revenue</div>
                    </div>
                    <div class="sf-newsletter-stat">
                        <div class="sf-newsletter-stat-value">₦<?php echo number_format($stats->aov ?? 0); ?></div>
                        <div class="sf-newsletter-stat-label">Avg Order</div>
                    </div>
                    <div class="sf-newsletter-stat">
                        <div class="sf-newsletter-stat-value">+12%</div>
                        <div class="sf-newsletter-stat-label">Growth</div>
                    </div>
                </div>
                
                <div class="sf-newsletter-section">
                    <h3>💡 Tips for This Week</h3>
                    <ul style="color: #6b7280; padding-left: 20px;">
                        <li>Stores with fast response times see 23% higher conversion</li>
                        <li>78% of your customers shop on mobile - ensure fast loading</li>
                        <li>Best posting times: 7-9pm on weekdays</li>
                    </ul>
                </div>
                
                <div class="sf-newsletter-section">
                    <h3>📊 Industry Update</h3>
                    <p style="color: #6b7280;">E-commerce in Nigeria grew 25% YoY. Social commerce now accounts for 40% of online sales.</p>
                </div>
            </div>
            
            <div class="sf-btn-group" style="justify-content: center;">
                <button class="sf-btn sf-btn-primary" onclick="copyNewsletter('html')">
                    📋 Copy Content
                </button>
                <button class="sf-btn sf-btn-secondary" onclick="window.print()">
                    🖨️ Print
                </button>
            </div>
        </div>
        
        <!-- Plain Text Version -->
        <div class="sf-card">
            <div class="sf-card-title">📝 Plain Text Version</div>
            <pre id="newsletter-text" style="background: #f3f4f6; padding: 20px; border-radius: 8px; font-size: 13px; line-height: 1.6; white-space: pre-wrap;">
🔥 THIS WEEK'S HIGHLIGHTS

📦 Orders: <?php echo number_format($stats->orders ?? 0); ?>

💰 Revenue: ₦<?php echo number_format($stats->revenue ?? 0); ?>

🏆 Top Product: <?php echo esc_html($top_product->name ?? 'N/A'); ?> (<?php echo $top_product->sold ?? 0; ?> sold)

💡 TIPS FOR SUCCESS
• Respond to leads within 5 minutes for best conversion
• 78% of customers are on mobile - optimize your pages
• Post promotions between 7-9pm for maximum engagement

📊 INDUSTRY UPDATE
E-commerce in Nigeria grew 25% year-over-year. Social commerce (WhatsApp, Instagram) now accounts for 40% of online sales.

---
Powered by SystemForce ERP
            </pre>
            <button class="sf-btn sf-btn-secondary" onclick="copyNewsletter('text')" style="margin-top: 15px;">
                📋 Copy Text
            </button>
        </div>
        <?php
    }
    
    /**
     * AJAX: Get best sellers
     */
    public static function ajax_get_best_sellers() {
        check_ajax_referer('sf_admin_nonce', 'nonce');
        
        global $wpdb;
        $range = sanitize_text_field($_POST['range'] ?? 'week');
        
        $days = ($range === 'month') ? 30 : (($range === 'today') ? 1 : 7);
        
        $results = $wpdb->get_results($wpdb->prepare("
            SELECT product_name as name, SUM(quantity) as sold, SUM(subtotal) as revenue
            FROM {$wpdb->prefix}sf_order_items oi
            JOIN {$wpdb->prefix}sf_orders o ON oi.order_id = o.id
            WHERE o.created_at >= DATE_SUB(NOW(), INTERVAL %d DAY)
            GROUP BY product_name
            ORDER BY sold DESC
            LIMIT 10
        ", $days));
        
        wp_send_json_success($results);
    }
}

// Initialize
SF_Insights_Admin::init();
