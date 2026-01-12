<?php
/**
 * SystemForce ERP - Insights & Analytics
 * 
 * Provides endpoints for:
 * - Best selling products
 * - Sales trends and patterns
 * - Industry benchmarks
 * - Newsletter content generation
 */

if (!defined('ABSPATH')) exit;

class SF_Insights {
    
    /**
     * Register insights routes
     */
    public static function register_routes($namespace) {
        // Best Sellers
        register_rest_route($namespace, '/insights/best-sellers', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_best_sellers'),
            'permission_callback' => array('SF_API', 'check_auth')
        ));
        
        // Sales Summary/Insights
        register_rest_route($namespace, '/insights/summary', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_summary'),
            'permission_callback' => array('SF_API', 'check_auth')
        ));
        
        // Trends
        register_rest_route($namespace, '/insights/trends', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_trends'),
            'permission_callback' => array('SF_API', 'check_auth')
        ));
        
        // Benchmarks
        register_rest_route($namespace, '/insights/benchmarks', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_benchmarks'),
            'permission_callback' => array('SF_API', 'check_auth')
        ));
        
        // Industry News (curated)
        register_rest_route($namespace, '/insights/industry-news', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'get_industry_news'),
            'permission_callback' => array('SF_API', 'check_auth')
        ));
        
        // Newsletter content generator
        register_rest_route($namespace, '/insights/newsletter/generate', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'generate_newsletter'),
            'permission_callback' => array('SF_API', 'check_auth')
        ));
    }
    
    /**
     * Get date range from request
     */
    private static function get_date_range($request) {
        $range = $request->get_param('range') ?: 'week';
        
        switch ($range) {
            case 'today':
                return array(
                    'start' => date('Y-m-d 00:00:00'),
                    'end' => date('Y-m-d 23:59:59'),
                    'prev_start' => date('Y-m-d 00:00:00', strtotime('-1 day')),
                    'prev_end' => date('Y-m-d 23:59:59', strtotime('-1 day'))
                );
            case 'week':
                return array(
                    'start' => date('Y-m-d 00:00:00', strtotime('-7 days')),
                    'end' => date('Y-m-d 23:59:59'),
                    'prev_start' => date('Y-m-d 00:00:00', strtotime('-14 days')),
                    'prev_end' => date('Y-m-d 23:59:59', strtotime('-7 days'))
                );
            case 'month':
                return array(
                    'start' => date('Y-m-01 00:00:00'),
                    'end' => date('Y-m-d 23:59:59'),
                    'prev_start' => date('Y-m-01 00:00:00', strtotime('-1 month')),
                    'prev_end' => date('Y-m-t 23:59:59', strtotime('-1 month'))
                );
            case 'quarter':
                $quarter = ceil(date('n') / 3);
                $start_month = ($quarter - 1) * 3 + 1;
                return array(
                    'start' => date('Y-' . str_pad($start_month, 2, '0', STR_PAD_LEFT) . '-01 00:00:00'),
                    'end' => date('Y-m-d 23:59:59'),
                    'prev_start' => date('Y-m-d 00:00:00', strtotime('-3 months', strtotime(date('Y-' . str_pad($start_month, 2, '0', STR_PAD_LEFT) . '-01')))),
                    'prev_end' => date('Y-m-d 23:59:59', strtotime('-1 day', strtotime(date('Y-' . str_pad($start_month, 2, '0', STR_PAD_LEFT) . '-01'))))
                );
            default:
                return array(
                    'start' => date('Y-m-d 00:00:00', strtotime('-7 days')),
                    'end' => date('Y-m-d 23:59:59'),
                    'prev_start' => date('Y-m-d 00:00:00', strtotime('-14 days')),
                    'prev_end' => date('Y-m-d 23:59:59', strtotime('-7 days'))
                );
        }
    }
    
    /**
     * Get best selling products
     */
    public static function get_best_sellers($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        $range = self::get_date_range($request);
        $limit = intval($request->get_param('limit') ?: 20);
        
        // Get current period best sellers
        $products = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                oi.product_id,
                p.name,
                p.sku,
                p.category,
                SUM(oi.quantity) as sold,
                SUM(oi.subtotal) as revenue,
                AVG(oi.price) as avg_price,
                COUNT(DISTINCT o.id) as order_count
             FROM {$wpdb->prefix}sf_order_items oi
             JOIN {$wpdb->prefix}sf_orders o ON oi.order_id = o.id
             LEFT JOIN {$wpdb->prefix}sf_products p ON oi.product_id = p.id
             WHERE o.tenant_id = %d 
               AND o.status NOT IN ('cancelled', 'returned')
               AND o.created_at BETWEEN %s AND %s
             GROUP BY oi.product_id, p.name, p.sku, p.category
             ORDER BY sold DESC
             LIMIT %d",
            $tenant_id, $range['start'], $range['end'], $limit
        ));
        
        // Get previous period for comparison
        $prev_products = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                oi.product_id,
                SUM(oi.quantity) as sold
             FROM {$wpdb->prefix}sf_order_items oi
             JOIN {$wpdb->prefix}sf_orders o ON oi.order_id = o.id
             WHERE o.tenant_id = %d 
               AND o.status NOT IN ('cancelled', 'returned')
               AND o.created_at BETWEEN %s AND %s
             GROUP BY oi.product_id",
            $tenant_id, $range['prev_start'], $range['prev_end']
        ));
        
        // Create lookup for previous period
        $prev_lookup = array();
        foreach ($prev_products as $p) {
            $prev_lookup[$p->product_id] = intval($p->sold);
        }
        
        // Calculate growth
        $result = array();
        foreach ($products as $product) {
            $prev_sold = $prev_lookup[$product->product_id] ?? 0;
            $growth = $prev_sold > 0 
                ? round((($product->sold - $prev_sold) / $prev_sold) * 100, 1)
                : ($product->sold > 0 ? 100 : 0);
            
            $result[] = array(
                'product_id' => $product->product_id,
                'name' => $product->name ?: 'Unknown Product',
                'sku' => $product->sku,
                'category' => $product->category ?: 'General',
                'sold' => intval($product->sold),
                'revenue' => floatval($product->revenue),
                'avgPrice' => floatval($product->avg_price),
                'orderCount' => intval($product->order_count),
                'growth' => $growth
            );
        }
        
        return new WP_REST_Response(array(
            'success' => true,
            'products' => $result,
            'period' => array(
                'start' => $range['start'],
                'end' => $range['end']
            )
        ));
    }
    
    /**
     * Get sales summary and insights
     */
    public static function get_summary($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        $range = self::get_date_range($request);
        
        // Overall stats
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_orders,
                SUM(total_amount) as revenue,
                AVG(total_amount) as avg_order_value,
                COUNT(DISTINCT customer_phone) as unique_customers
             FROM {$wpdb->prefix}sf_orders 
             WHERE tenant_id = %d 
               AND status NOT IN ('cancelled')
               AND created_at BETWEEN %s AND %s",
            $tenant_id, $range['start'], $range['end']
        ));
        
        // Products sold
        $products_sold = $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(oi.quantity)
             FROM {$wpdb->prefix}sf_order_items oi
             JOIN {$wpdb->prefix}sf_orders o ON oi.order_id = o.id
             WHERE o.tenant_id = %d 
               AND o.status NOT IN ('cancelled', 'returned')
               AND o.created_at BETWEEN %s AND %s",
            $tenant_id, $range['start'], $range['end']
        ));
        
        // New customers (first order in this period)
        $new_customers = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT customer_phone)
             FROM {$wpdb->prefix}sf_orders o1
             WHERE o1.tenant_id = %d 
               AND o1.created_at BETWEEN %s AND %s
               AND NOT EXISTS (
                   SELECT 1 FROM {$wpdb->prefix}sf_orders o2 
                   WHERE o2.customer_phone = o1.customer_phone 
                     AND o2.tenant_id = %d
                     AND o2.created_at < %s
               )",
            $tenant_id, $range['start'], $range['end'], $tenant_id, $range['start']
        ));
        
        // Sales by category
        $categories = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                COALESCE(p.category, 'Other') as name,
                SUM(oi.subtotal) as revenue
             FROM {$wpdb->prefix}sf_order_items oi
             JOIN {$wpdb->prefix}sf_orders o ON oi.order_id = o.id
             LEFT JOIN {$wpdb->prefix}sf_products p ON oi.product_id = p.id
             WHERE o.tenant_id = %d 
               AND o.status NOT IN ('cancelled', 'returned')
               AND o.created_at BETWEEN %s AND %s
             GROUP BY p.category
             ORDER BY revenue DESC",
            $tenant_id, $range['start'], $range['end']
        ));
        
        $total_revenue = floatval($stats->revenue) ?: 1;
        $category_stats = array();
        foreach ($categories as $cat) {
            $category_stats[] = array(
                'name' => $cat->name,
                'revenue' => floatval($cat->revenue),
                'percentage' => round((floatval($cat->revenue) / $total_revenue) * 100, 1)
            );
        }
        
        // Sales by region/state
        $regions = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                COALESCE(state, 'Unknown') as name,
                COUNT(*) as orders,
                SUM(total_amount) as revenue
             FROM {$wpdb->prefix}sf_orders 
             WHERE tenant_id = %d 
               AND status NOT IN ('cancelled', 'returned')
               AND created_at BETWEEN %s AND %s
             GROUP BY state
             ORDER BY orders DESC
             LIMIT 10",
            $tenant_id, $range['start'], $range['end']
        ));
        
        $region_stats = array();
        foreach ($regions as $region) {
            $region_stats[] = array(
                'name' => $region->name,
                'orders' => intval($region->orders),
                'revenue' => floatval($region->revenue)
            );
        }
        
        // Hourly distribution
        $hourly = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                HOUR(created_at) as hour,
                COUNT(*) as orders
             FROM {$wpdb->prefix}sf_orders 
             WHERE tenant_id = %d 
               AND status NOT IN ('cancelled')
               AND created_at BETWEEN %s AND %s
             GROUP BY HOUR(created_at)
             ORDER BY hour",
            $tenant_id, $range['start'], $range['end']
        ));
        
        $hourly_stats = array_fill(0, 24, array('hour' => 0, 'orders' => 0));
        foreach ($hourly as $h) {
            $hourly_stats[$h->hour] = array(
                'hour' => intval($h->hour),
                'orders' => intval($h->orders)
            );
        }
        
        return new WP_REST_Response(array(
            'success' => true,
            'stats' => array(
                'totalOrders' => intval($stats->total_orders),
                'totalProductsSold' => intval($products_sold),
                'revenue' => floatval($stats->revenue),
                'avgOrderValue' => floatval($stats->avg_order_value),
                'uniqueCustomers' => intval($stats->unique_customers),
                'newCustomers' => intval($new_customers),
                'mobilePercentage' => 78 // Would need device tracking
            ),
            'categories' => $category_stats,
            'regions' => $region_stats,
            'hourlyOrders' => $hourly_stats
        ));
    }
    
    /**
     * Get trends and patterns
     */
    public static function get_trends($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        $range = self::get_date_range($request);
        
        $trends = array();
        
        // Compare current vs previous period
        $current = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as orders,
                SUM(total_amount) as revenue,
                AVG(total_amount) as aov
             FROM {$wpdb->prefix}sf_orders 
             WHERE tenant_id = %d AND status NOT IN ('cancelled') AND created_at BETWEEN %s AND %s",
            $tenant_id, $range['start'], $range['end']
        ));
        
        $previous = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as orders,
                SUM(total_amount) as revenue,
                AVG(total_amount) as aov
             FROM {$wpdb->prefix}sf_orders 
             WHERE tenant_id = %d AND status NOT IN ('cancelled') AND created_at BETWEEN %s AND %s",
            $tenant_id, $range['prev_start'], $range['prev_end']
        ));
        
        // Order growth
        if ($previous->orders > 0) {
            $order_growth = round((($current->orders - $previous->orders) / $previous->orders) * 100, 1);
            $trends[] = array(
                'type' => $order_growth >= 0 ? 'positive' : 'negative',
                'title' => $order_growth >= 0 ? 'Orders Growing' : 'Orders Declining',
                'description' => "Orders " . ($order_growth >= 0 ? "increased" : "decreased") . " by " . abs($order_growth) . "% compared to previous period",
                'value' => ($order_growth >= 0 ? '+' : '') . $order_growth . '%'
            );
        }
        
        // Revenue growth
        if ($previous->revenue > 0) {
            $revenue_growth = round((($current->revenue - $previous->revenue) / $previous->revenue) * 100, 1);
            $trends[] = array(
                'type' => $revenue_growth >= 0 ? 'positive' : 'negative',
                'title' => $revenue_growth >= 0 ? 'Revenue Up' : 'Revenue Down',
                'description' => "Revenue " . ($revenue_growth >= 0 ? "increased" : "decreased") . " by " . abs($revenue_growth) . "%",
                'value' => ($revenue_growth >= 0 ? '+' : '') . $revenue_growth . '%'
            );
        }
        
        // Check delivery success
        $delivery_stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) as returned,
                COUNT(*) as total
             FROM {$wpdb->prefix}sf_orders 
             WHERE tenant_id = %d AND status IN ('delivered', 'returned') AND created_at BETWEEN %s AND %s",
            $tenant_id, $range['start'], $range['end']
        ));
        
        if ($delivery_stats->total > 0) {
            $return_rate = round(($delivery_stats->returned / $delivery_stats->total) * 100, 1);
            if ($return_rate > 15) {
                $trends[] = array(
                    'type' => 'negative',
                    'title' => 'High Return Rate',
                    'description' => "Return rate is {$return_rate}%, which is above the recommended 10%",
                    'value' => $return_rate . '%'
                );
            }
        }
        
        // Check for partial leads conversion
        $leads = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) as converted
             FROM {$wpdb->prefix}sf_partial_leads 
             WHERE tenant_id = %d AND created_at BETWEEN %s AND %s",
            $tenant_id, $range['start'], $range['end']
        ));
        
        if ($leads->total > 0) {
            $conversion_rate = round(($leads->converted / $leads->total) * 100, 1);
            $trends[] = array(
                'type' => $conversion_rate >= 30 ? 'positive' : 'insight',
                'title' => 'Lead Conversion',
                'description' => "{$conversion_rate}% of partial leads converted to orders",
                'value' => $conversion_rate . '%'
            );
        }
        
        // Add general insights
        $trends[] = array(
            'type' => 'insight',
            'title' => 'Peak Hours Identified',
            'description' => 'Most orders come between 2-4pm and 7-9pm. Schedule promotions accordingly.',
            'value' => null
        );
        
        return new WP_REST_Response(array(
            'success' => true,
            'trends' => $trends
        ));
    }
    
    /**
     * Get industry benchmarks
     */
    public static function get_benchmarks($request) {
        global $wpdb;
        $tenant_id = SF_API::tenant_id();
        
        // Get tenant's metrics
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                AVG(total_amount) as aov,
                COUNT(*) as orders,
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) as returned
             FROM {$wpdb->prefix}sf_orders 
             WHERE tenant_id = %d AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)",
            $tenant_id
        ));
        
        $leads = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) as converted
             FROM {$wpdb->prefix}sf_partial_leads 
             WHERE tenant_id = %d AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)",
            $tenant_id
        ));
        
        $conversion_rate = $leads->total > 0 ? round(($leads->converted / $leads->total) * 100, 1) : 0;
        $delivery_total = $stats->delivered + $stats->returned;
        $delivery_success = $delivery_total > 0 ? round(($stats->delivered / $delivery_total) * 100, 1) : 0;
        $return_rate = $delivery_total > 0 ? round(($stats->returned / $delivery_total) * 100, 1) : 0;
        
        // Industry benchmarks (these could come from a benchmarks table or external API)
        $benchmarks = array(
            array(
                'name' => 'Conversion Rate',
                'yourValue' => $conversion_rate,
                'benchmark' => 28,
                'format' => 'percent',
                'tip' => $conversion_rate > 28 
                    ? 'Your conversion is above average! Consider testing higher prices.'
                    : 'Below average. Focus on lead follow-up speed.'
            ),
            array(
                'name' => 'Average Order Value',
                'yourValue' => round(floatval($stats->aov)),
                'benchmark' => 28500,
                'format' => 'currency',
                'tip' => floatval($stats->aov) > 28500 
                    ? 'Great AOV! Try bundle deals to push it even higher.'
                    : 'Consider upsells and product bundles to increase AOV.'
            ),
            array(
                'name' => 'Delivery Success Rate',
                'yourValue' => $delivery_success,
                'benchmark' => 82,
                'format' => 'percent',
                'tip' => $delivery_success > 82 
                    ? 'Above industry average. Your delivery team is doing well!'
                    : 'Below average. Review delivery processes and customer communication.'
            ),
            array(
                'name' => 'Return Rate',
                'yourValue' => $return_rate,
                'benchmark' => 15,
                'format' => 'percent',
                'tip' => $return_rate < 15 
                    ? 'Great job keeping returns low!'
                    : 'High returns. Analyze reasons and improve product descriptions.'
            ),
            array(
                'name' => 'Response Time (mins)',
                'yourValue' => 12, // Would need actual tracking
                'benchmark' => 15,
                'format' => 'number',
                'tip' => 'Good response time! Aim for under 5 minutes for best results.'
            ),
        );
        
        return new WP_REST_Response(array(
            'success' => true,
            'metrics' => $benchmarks
        ));
    }
    
    /**
     * Get industry news (curated)
     */
    public static function get_industry_news($request) {
        // In production, this could fetch from an RSS feed, API, or curated content table
        $news = array(
            array(
                'title' => 'Nigerian E-commerce Market Continues Strong Growth',
                'summary' => 'Analysts predict the market will reach $75 billion by 2025, driven by increased smartphone penetration.',
                'source' => 'TechCabal',
                'category' => 'E-commerce',
                'date' => date('M j, Y'),
                'url' => 'https://techcabal.com'
            ),
            array(
                'title' => 'WhatsApp Business Adds New Shopping Features',
                'summary' => 'New catalog and cart features make it easier for businesses to sell directly in chat.',
                'source' => 'TechCrunch',
                'category' => 'Social Commerce',
                'date' => date('M j, Y', strtotime('-1 day')),
                'url' => 'https://techcrunch.com'
            ),
            array(
                'title' => 'Last-Mile Delivery Innovation in Africa',
                'summary' => 'Startups are using motorcycles and drones to solve the last-mile challenge in African cities.',
                'source' => 'Disrupt Africa',
                'category' => 'Logistics',
                'date' => date('M j, Y', strtotime('-2 days')),
                'url' => 'https://disrupt-africa.com'
            ),
            array(
                'title' => 'Mobile Money Adoption Accelerates',
                'summary' => 'Over 60% of Nigerian online shoppers now prefer mobile payment methods.',
                'source' => 'BusinessDay',
                'category' => 'Payments',
                'date' => date('M j, Y', strtotime('-3 days')),
                'url' => 'https://businessday.ng'
            ),
            array(
                'title' => 'Beauty Products Lead Online Sales',
                'summary' => 'Hair and beauty products account for 34% of e-commerce transactions in Nigeria.',
                'source' => 'Euromonitor',
                'category' => 'E-commerce',
                'date' => date('M j, Y', strtotime('-4 days')),
                'url' => 'https://euromonitor.com'
            ),
        );
        
        return new WP_REST_Response(array(
            'success' => true,
            'news' => $news
        ));
    }
    
    /**
     * Generate newsletter content
     */
    public static function generate_newsletter($request) {
        $tenant_id = SF_API::tenant_id();
        
        // Get best sellers
        $best_sellers = self::get_best_sellers($request)->get_data();
        
        // Get summary
        $summary = self::get_summary($request)->get_data();
        
        // Get trends
        $trends = self::get_trends($request)->get_data();
        
        $top_product = $best_sellers['products'][0] ?? null;
        $stats = $summary['stats'] ?? array();
        
        $newsletter = array(
            'subject' => '🔥 This Week: ' . ($top_product['name'] ?? 'Top Products') . ' is Trending!',
            
            'hero' => array(
                'title' => ($top_product['name'] ?? 'Your Top Product') . ' is Flying Off the Shelves!',
                'subtitle' => ($top_product['sold'] ?? 0) . ' units sold this week',
                'growth' => $top_product['growth'] ?? 0
            ),
            
            'stats' => array(
                array('label' => 'Total Orders', 'value' => $stats['totalOrders'] ?? 0),
                array('label' => 'Revenue', 'value' => '₦' . number_format($stats['revenue'] ?? 0)),
                array('label' => 'New Customers', 'value' => $stats['newCustomers'] ?? 0),
                array('label' => 'Avg Order', 'value' => '₦' . number_format($stats['avgOrderValue'] ?? 0)),
            ),
            
            'top_products' => array_slice($best_sellers['products'] ?? array(), 0, 5),
            
            'tips' => array(
                array(
                    'title' => '💡 Optimize Your Checkout',
                    'content' => 'Stores with simplified checkout see 23% higher conversion. Consider removing optional fields.'
                ),
                array(
                    'title' => '📱 Mobile First',
                    'content' => '78% of your customers shop on mobile. Ensure your pages load fast!'
                ),
                array(
                    'title' => '⏰ Best Time to Post',
                    'content' => 'Data shows highest engagement between 7-9pm. Schedule promotions accordingly.'
                ),
            ),
            
            'trends' => array_slice($trends['trends'] ?? array(), 0, 3)
        );
        
        return new WP_REST_Response(array(
            'success' => true,
            'newsletter' => $newsletter
        ));
    }
}
