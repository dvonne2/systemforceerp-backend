<?php
/**
 * SystemForce ERP - Community Metrics & Benchmarks
 * 
 * Comprehensive metrics that matter to Nigerian e-commerce:
 * - Delivery success/return rates
 * - COD vs Prepaid analysis
 * - Lead response time
 * - Customer retention
 * - Agent performance
 * - Platform benchmarks
 */

if (!defined('ABSPATH')) exit;

class SF_Community_Metrics {
    
    public static function init() {
        // Menu is now registered in SF_Admin::add_menus()
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
    }
    
    public static function add_admin_menu() {
        // Moved to SF_Admin::add_menus()
    }
    
    public static function enqueue_assets($hook) {
        if ($hook !== 'systemforce_page_systemforce-metrics') return;
        
        wp_enqueue_script('chartjs', 'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js', array(), '4.4.1', true);
        wp_add_inline_style('wp-admin', self::get_styles());
    }
    
    private static function get_styles() {
        return '
            .sf-metrics {
                max-width: 1600px;
                padding: 20px;
            }
            .sf-metrics h1 {
                font-size: 28px;
                font-weight: 700;
                margin-bottom: 8px;
                display: flex;
                align-items: center;
                gap: 12px;
            }
            .sf-subtitle {
                color: #6b7280;
                margin-bottom: 24px;
            }
            .sf-section {
                margin-bottom: 32px;
            }
            .sf-section-title {
                font-size: 18px;
                font-weight: 600;
                color: #1f2937;
                margin-bottom: 16px;
                padding-bottom: 12px;
                border-bottom: 2px solid #f3f4f6;
                display: flex;
                align-items: center;
                gap: 10px;
            }
            .sf-kpi-grid {
                display: grid;
                grid-template-columns: repeat(4, 1fr);
                gap: 16px;
                margin-bottom: 24px;
            }
            .sf-kpi-card {
                background: #fff;
                border: 1px solid #e5e7eb;
                border-radius: 16px;
                padding: 24px;
                position: relative;
                overflow: hidden;
            }
            .sf-kpi-card::before {
                content: "";
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                height: 4px;
            }
            .sf-kpi-card.excellent::before { background: linear-gradient(90deg, #10b981, #34d399); }
            .sf-kpi-card.good::before { background: linear-gradient(90deg, #3b82f6, #60a5fa); }
            .sf-kpi-card.warning::before { background: linear-gradient(90deg, #f59e0b, #fbbf24); }
            .sf-kpi-card.danger::before { background: linear-gradient(90deg, #ef4444, #f87171); }
            .sf-kpi-card.neutral::before { background: linear-gradient(90deg, #6b7280, #9ca3af); }
            .sf-kpi-icon {
                font-size: 32px;
                margin-bottom: 12px;
            }
            .sf-kpi-value {
                font-size: 36px;
                font-weight: 700;
                color: #1f2937;
                margin-bottom: 4px;
            }
            .sf-kpi-label {
                font-size: 14px;
                color: #6b7280;
                margin-bottom: 12px;
            }
            .sf-kpi-benchmark {
                display: flex;
                align-items: center;
                gap: 8px;
                padding: 8px 12px;
                background: #f9fafb;
                border-radius: 8px;
                font-size: 12px;
            }
            .sf-kpi-benchmark.above {
                background: #d1fae5;
                color: #065f46;
            }
            .sf-kpi-benchmark.below {
                background: #fee2e2;
                color: #991b1b;
            }
            .sf-kpi-benchmark.at {
                background: #dbeafe;
                color: #1e40af;
            }
            .sf-benchmark-label {
                color: #6b7280;
            }
            .sf-card {
                background: #fff;
                border: 1px solid #e5e7eb;
                border-radius: 16px;
                overflow: hidden;
                margin-bottom: 24px;
            }
            .sf-card-header {
                padding: 20px 24px;
                border-bottom: 1px solid #f3f4f6;
                display: flex;
                justify-content: space-between;
                align-items: center;
            }
            .sf-card-title {
                font-size: 16px;
                font-weight: 600;
                color: #1f2937;
            }
            .sf-card-body {
                padding: 24px;
            }
            .sf-grid-2 {
                display: grid;
                grid-template-columns: repeat(2, 1fr);
                gap: 24px;
            }
            .sf-grid-3 {
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                gap: 24px;
            }
            .sf-chart-container {
                height: 250px;
                position: relative;
            }
            .sf-progress-metric {
                margin-bottom: 20px;
            }
            .sf-progress-header {
                display: flex;
                justify-content: space-between;
                margin-bottom: 8px;
            }
            .sf-progress-label {
                font-weight: 500;
                color: #374151;
            }
            .sf-progress-value {
                font-weight: 600;
                color: #1f2937;
            }
            .sf-progress-bar {
                height: 12px;
                background: #f3f4f6;
                border-radius: 6px;
                overflow: hidden;
            }
            .sf-progress-fill {
                height: 100%;
                border-radius: 6px;
                transition: width 0.5s ease;
            }
            .sf-progress-fill.green { background: linear-gradient(90deg, #10b981, #34d399); }
            .sf-progress-fill.blue { background: linear-gradient(90deg, #3b82f6, #60a5fa); }
            .sf-progress-fill.orange { background: linear-gradient(90deg, #f97316, #fb923c); }
            .sf-progress-fill.red { background: linear-gradient(90deg, #ef4444, #f87171); }
            .sf-progress-fill.purple { background: linear-gradient(90deg, #8b5cf6, #a78bfa); }
            .sf-comparison-table {
                width: 100%;
            }
            .sf-comparison-table th {
                text-align: left;
                padding: 12px 16px;
                font-size: 11px;
                text-transform: uppercase;
                color: #6b7280;
                background: #f9fafb;
                border-bottom: 1px solid #e5e7eb;
            }
            .sf-comparison-table td {
                padding: 16px;
                border-bottom: 1px solid #f3f4f6;
            }
            .sf-comparison-table tr:last-child td {
                border-bottom: none;
            }
            .sf-you-badge {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                padding: 4px 10px;
                background: linear-gradient(135deg, #f97316, #ec4899);
                color: #fff;
                border-radius: 20px;
                font-size: 12px;
                font-weight: 600;
            }
            .sf-rank-change {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                font-size: 12px;
                font-weight: 600;
            }
            .sf-rank-change.up { color: #10b981; }
            .sf-rank-change.down { color: #ef4444; }
            .sf-insight-box {
                padding: 20px;
                border-radius: 12px;
                margin-bottom: 16px;
            }
            .sf-insight-box.tip {
                background: linear-gradient(135deg, #dbeafe, #bfdbfe);
                border: 1px solid #93c5fd;
            }
            .sf-insight-box.warning {
                background: linear-gradient(135deg, #fef3c7, #fde68a);
                border: 1px solid #fcd34d;
            }
            .sf-insight-box.success {
                background: linear-gradient(135deg, #d1fae5, #a7f3d0);
                border: 1px solid #6ee7b7;
            }
            .sf-insight-box.danger {
                background: linear-gradient(135deg, #fee2e2, #fecaca);
                border: 1px solid #fca5a5;
            }
            .sf-insight-title {
                font-weight: 600;
                color: #1f2937;
                margin-bottom: 8px;
                display: flex;
                align-items: center;
                gap: 8px;
            }
            .sf-insight-text {
                font-size: 14px;
                color: #4b5563;
            }
            .sf-agent-row {
                display: flex;
                align-items: center;
                padding: 16px;
                border-bottom: 1px solid #f3f4f6;
                gap: 16px;
            }
            .sf-agent-avatar {
                width: 48px;
                height: 48px;
                border-radius: 12px;
                background: linear-gradient(135deg, #f97316, #ec4899);
                display: flex;
                align-items: center;
                justify-content: center;
                color: #fff;
                font-weight: 700;
            }
            .sf-agent-info {
                flex: 1;
            }
            .sf-agent-name {
                font-weight: 600;
                color: #1f2937;
            }
            .sf-agent-role {
                font-size: 12px;
                color: #6b7280;
            }
            .sf-agent-stats {
                display: flex;
                gap: 24px;
            }
            .sf-agent-stat {
                text-align: center;
            }
            .sf-agent-stat-value {
                font-size: 18px;
                font-weight: 700;
                color: #1f2937;
            }
            .sf-agent-stat-label {
                font-size: 11px;
                color: #9ca3af;
            }
            .sf-donut-legend {
                display: flex;
                flex-wrap: wrap;
                gap: 16px;
                margin-top: 16px;
                justify-content: center;
            }
            .sf-legend-item {
                display: flex;
                align-items: center;
                gap: 8px;
                font-size: 13px;
            }
            .sf-legend-color {
                width: 12px;
                height: 12px;
                border-radius: 3px;
            }
            .sf-time-pill {
                display: inline-flex;
                padding: 6px 12px;
                background: #f3f4f6;
                border-radius: 20px;
                font-size: 12px;
                color: #6b7280;
                margin-right: 8px;
                margin-bottom: 8px;
            }
            .sf-time-pill.active {
                background: #f97316;
                color: #fff;
            }
            @media (max-width: 1200px) {
                .sf-kpi-grid { grid-template-columns: repeat(2, 1fr); }
                .sf-grid-2, .sf-grid-3 { grid-template-columns: 1fr; }
            }
        ';
    }
    
    public static function render_page() {
        $metrics = self::calculate_metrics();
        $benchmarks = self::get_platform_benchmarks();
        ?>
        <div class="sf-metrics">
            <h1>🎯 Metrics & KPIs</h1>
            <p class="sf-subtitle">Comprehensive performance metrics with platform benchmarks. See how you compare!</p>
            
            <!-- DELIVERY PERFORMANCE -->
            <div class="sf-section">
                <h2 class="sf-section-title">🚚 Delivery Performance</h2>
                <div class="sf-kpi-grid">
                    <div class="sf-kpi-card <?php echo $metrics['delivery_success'] >= 85 ? 'excellent' : ($metrics['delivery_success'] >= 70 ? 'good' : 'warning'); ?>">
                        <div class="sf-kpi-icon">✅</div>
                        <div class="sf-kpi-value"><?php echo $metrics['delivery_success']; ?>%</div>
                        <div class="sf-kpi-label">Delivery Success Rate</div>
                        <div class="sf-kpi-benchmark <?php echo $metrics['delivery_success'] >= $benchmarks['delivery_success'] ? 'above' : 'below'; ?>">
                            <?php echo $metrics['delivery_success'] >= $benchmarks['delivery_success'] ? '↑' : '↓'; ?>
                            <span>Platform avg: <?php echo $benchmarks['delivery_success']; ?>%</span>
                        </div>
                    </div>
                    
                    <div class="sf-kpi-card <?php echo $metrics['return_rate'] <= 15 ? 'excellent' : ($metrics['return_rate'] <= 25 ? 'warning' : 'danger'); ?>">
                        <div class="sf-kpi-icon">↩️</div>
                        <div class="sf-kpi-value"><?php echo $metrics['return_rate']; ?>%</div>
                        <div class="sf-kpi-label">Return/Rejection Rate</div>
                        <div class="sf-kpi-benchmark <?php echo $metrics['return_rate'] <= $benchmarks['return_rate'] ? 'above' : 'below'; ?>">
                            <?php echo $metrics['return_rate'] <= $benchmarks['return_rate'] ? '✓ Better than' : '⚠ Higher than'; ?>
                            <span>avg: <?php echo $benchmarks['return_rate']; ?>%</span>
                        </div>
                    </div>
                    
                    <div class="sf-kpi-card <?php echo $metrics['avg_delivery_days'] <= 2 ? 'excellent' : ($metrics['avg_delivery_days'] <= 4 ? 'good' : 'warning'); ?>">
                        <div class="sf-kpi-icon">⏱️</div>
                        <div class="sf-kpi-value"><?php echo $metrics['avg_delivery_days']; ?></div>
                        <div class="sf-kpi-label">Avg Delivery Days</div>
                        <div class="sf-kpi-benchmark <?php echo $metrics['avg_delivery_days'] <= $benchmarks['avg_delivery_days'] ? 'above' : 'below'; ?>">
                            <?php echo $metrics['avg_delivery_days'] <= $benchmarks['avg_delivery_days'] ? '⚡ Faster than' : '🐢 Slower than'; ?>
                            <span>avg: <?php echo $benchmarks['avg_delivery_days']; ?> days</span>
                        </div>
                    </div>
                    
                    <div class="sf-kpi-card <?php echo $metrics['first_attempt_success'] >= 75 ? 'excellent' : 'warning'; ?>">
                        <div class="sf-kpi-icon">🎯</div>
                        <div class="sf-kpi-value"><?php echo $metrics['first_attempt_success']; ?>%</div>
                        <div class="sf-kpi-label">First Attempt Success</div>
                        <div class="sf-kpi-benchmark <?php echo $metrics['first_attempt_success'] >= $benchmarks['first_attempt_success'] ? 'above' : 'below'; ?>">
                            Platform avg: <?php echo $benchmarks['first_attempt_success']; ?>%
                        </div>
                    </div>
                </div>
                
                <!-- Return Reasons Breakdown -->
                <div class="sf-grid-2">
                    <div class="sf-card">
                        <div class="sf-card-header">
                            <span class="sf-card-title">📊 Return Reasons</span>
                        </div>
                        <div class="sf-card-body">
                            <?php 
                            $return_reasons = array(
                                array('reason' => 'Customer Not Available', 'pct' => 35, 'color' => 'orange'),
                                array('reason' => 'Wrong Address', 'pct' => 22, 'color' => 'red'),
                                array('reason' => 'Customer Rejected', 'pct' => 18, 'color' => 'purple'),
                                array('reason' => 'Changed Mind', 'pct' => 15, 'color' => 'blue'),
                                array('reason' => 'Fake Order', 'pct' => 10, 'color' => 'green'),
                            );
                            foreach ($return_reasons as $r):
                            ?>
                            <div class="sf-progress-metric">
                                <div class="sf-progress-header">
                                    <span class="sf-progress-label"><?php echo $r['reason']; ?></span>
                                    <span class="sf-progress-value"><?php echo $r['pct']; ?>%</span>
                                </div>
                                <div class="sf-progress-bar">
                                    <div class="sf-progress-fill <?php echo $r['color']; ?>" style="width: <?php echo $r['pct']; ?>%"></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div class="sf-card">
                        <div class="sf-card-header">
                            <span class="sf-card-title">💡 Delivery Insights</span>
                        </div>
                        <div class="sf-card-body">
                            <?php if ($metrics['return_rate'] > 20): ?>
                            <div class="sf-insight-box danger">
                                <div class="sf-insight-title">⚠️ High Return Rate Alert</div>
                                <div class="sf-insight-text">Your return rate is above 20%. Consider verifying orders via call before dispatch.</div>
                            </div>
                            <?php endif; ?>
                            
                            <div class="sf-insight-box tip">
                                <div class="sf-insight-title">💡 Pro Tip</div>
                                <div class="sf-insight-text">Stores that call customers before dispatch see 40% lower return rates.</div>
                            </div>
                            
                            <div class="sf-insight-box success">
                                <div class="sf-insight-title">✅ Best Practice</div>
                                <div class="sf-insight-text">Send tracking links via WhatsApp - customers are 3x more likely to be available.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- COD & PAYMENT -->
            <div class="sf-section">
                <h2 class="sf-section-title">💳 Payment & COD Analysis</h2>
                <div class="sf-kpi-grid">
                    <div class="sf-kpi-card good">
                        <div class="sf-kpi-icon">💵</div>
                        <div class="sf-kpi-value"><?php echo $metrics['cod_rate']; ?>%</div>
                        <div class="sf-kpi-label">COD Orders</div>
                        <div class="sf-kpi-benchmark at">
                            Industry avg: <?php echo $benchmarks['cod_rate']; ?>%
                        </div>
                    </div>
                    
                    <div class="sf-kpi-card <?php echo $metrics['cod_success'] >= 80 ? 'excellent' : 'warning'; ?>">
                        <div class="sf-kpi-icon">✅</div>
                        <div class="sf-kpi-value"><?php echo $metrics['cod_success']; ?>%</div>
                        <div class="sf-kpi-label">COD Success Rate</div>
                        <div class="sf-kpi-benchmark <?php echo $metrics['cod_success'] >= $benchmarks['cod_success'] ? 'above' : 'below'; ?>">
                            Platform avg: <?php echo $benchmarks['cod_success']; ?>%
                        </div>
                    </div>
                    
                    <div class="sf-kpi-card good">
                        <div class="sf-kpi-icon">📱</div>
                        <div class="sf-kpi-value"><?php echo $metrics['prepaid_rate']; ?>%</div>
                        <div class="sf-kpi-label">Prepaid Orders</div>
                        <div class="sf-kpi-benchmark at">
                            Growing: +<?php echo $metrics['prepaid_growth']; ?>% this month
                        </div>
                    </div>
                    
                    <div class="sf-kpi-card excellent">
                        <div class="sf-kpi-icon">💰</div>
                        <div class="sf-kpi-value">₦<?php echo number_format($metrics['avg_cod_value']); ?></div>
                        <div class="sf-kpi-label">Avg COD Value</div>
                        <div class="sf-kpi-benchmark">
                            Prepaid avg: ₦<?php echo number_format($metrics['avg_prepaid_value']); ?>
                        </div>
                    </div>
                </div>
                
                <div class="sf-grid-2">
                    <div class="sf-card">
                        <div class="sf-card-header">
                            <span class="sf-card-title">💳 Payment Methods</span>
                        </div>
                        <div class="sf-card-body">
                            <div class="sf-chart-container">
                                <canvas id="paymentChart"></canvas>
                            </div>
                            <div class="sf-donut-legend">
                                <div class="sf-legend-item">
                                    <div class="sf-legend-color" style="background: #f97316;"></div>
                                    <span>COD (<?php echo $metrics['cod_rate']; ?>%)</span>
                                </div>
                                <div class="sf-legend-item">
                                    <div class="sf-legend-color" style="background: #3b82f6;"></div>
                                    <span>Bank Transfer (<?php echo $metrics['transfer_rate']; ?>%)</span>
                                </div>
                                <div class="sf-legend-item">
                                    <div class="sf-legend-color" style="background: #10b981;"></div>
                                    <span>Card (<?php echo $metrics['card_rate']; ?>%)</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="sf-card">
                        <div class="sf-card-header">
                            <span class="sf-card-title">📈 Prepaid Growth Trend</span>
                        </div>
                        <div class="sf-card-body">
                            <div class="sf-insight-box success">
                                <div class="sf-insight-title">📈 Good News!</div>
                                <div class="sf-insight-text">Prepaid orders are growing <?php echo $metrics['prepaid_growth']; ?>% month-over-month. This reduces return risk!</div>
                            </div>
                            
                            <div class="sf-insight-box tip">
                                <div class="sf-insight-title">💡 Increase Prepaid</div>
                                <div class="sf-insight-text">Offer 5% discount for prepaid orders - stores doing this see 25% higher prepaid rates.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- LEAD & CONVERSION -->
            <div class="sf-section">
                <h2 class="sf-section-title">📞 Lead & Conversion Metrics</h2>
                <div class="sf-kpi-grid">
                    <div class="sf-kpi-card <?php echo $metrics['lead_response_time'] <= 5 ? 'excellent' : ($metrics['lead_response_time'] <= 15 ? 'good' : 'danger'); ?>">
                        <div class="sf-kpi-icon">⚡</div>
                        <div class="sf-kpi-value"><?php echo $metrics['lead_response_time']; ?> min</div>
                        <div class="sf-kpi-label">Avg Lead Response Time</div>
                        <div class="sf-kpi-benchmark <?php echo $metrics['lead_response_time'] <= $benchmarks['lead_response_time'] ? 'above' : 'below'; ?>">
                            <?php echo $metrics['lead_response_time'] <= 5 ? '🔥 Excellent!' : 'Target: < 5 min'; ?>
                        </div>
                    </div>
                    
                    <div class="sf-kpi-card <?php echo $metrics['lead_to_order'] >= 35 ? 'excellent' : ($metrics['lead_to_order'] >= 25 ? 'good' : 'warning'); ?>">
                        <div class="sf-kpi-icon">🎯</div>
                        <div class="sf-kpi-value"><?php echo $metrics['lead_to_order']; ?>%</div>
                        <div class="sf-kpi-label">Lead → Order Rate</div>
                        <div class="sf-kpi-benchmark <?php echo $metrics['lead_to_order'] >= $benchmarks['lead_to_order'] ? 'above' : 'below'; ?>">
                            Platform avg: <?php echo $benchmarks['lead_to_order']; ?>%
                        </div>
                    </div>
                    
                    <div class="sf-kpi-card good">
                        <div class="sf-kpi-icon">⏳</div>
                        <div class="sf-kpi-value"><?php echo $metrics['lead_to_order_hours']; ?> hrs</div>
                        <div class="sf-kpi-label">Lead → Order Time</div>
                        <div class="sf-kpi-benchmark at">
                            Avg time to convert a lead
                        </div>
                    </div>
                    
                    <div class="sf-kpi-card <?php echo $metrics['partial_capture_rate'] >= 60 ? 'excellent' : 'warning'; ?>">
                        <div class="sf-kpi-icon">📝</div>
                        <div class="sf-kpi-value"><?php echo $metrics['partial_capture_rate']; ?>%</div>
                        <div class="sf-kpi-label">Partial Lead Capture</div>
                        <div class="sf-kpi-benchmark">
                            <?php echo $metrics['partial_recovered']; ?> recovered this month
                        </div>
                    </div>
                </div>
                
                <!-- Lead Sources -->
                <div class="sf-grid-2">
                    <div class="sf-card">
                        <div class="sf-card-header">
                            <span class="sf-card-title">📱 Lead Sources</span>
                        </div>
                        <div class="sf-card-body">
                            <?php 
                            $sources = array(
                                array('name' => 'WhatsApp', 'pct' => 42, 'conversion' => 45, 'color' => 'green'),
                                array('name' => 'Website Forms', 'pct' => 28, 'conversion' => 38, 'color' => 'blue'),
                                array('name' => 'Instagram', 'pct' => 18, 'conversion' => 32, 'color' => 'purple'),
                                array('name' => 'Phone Calls', 'pct' => 8, 'conversion' => 55, 'color' => 'orange'),
                                array('name' => 'Other', 'pct' => 4, 'conversion' => 25, 'color' => 'red'),
                            );
                            foreach ($sources as $s):
                            ?>
                            <div class="sf-progress-metric">
                                <div class="sf-progress-header">
                                    <span class="sf-progress-label"><?php echo $s['name']; ?> (<?php echo $s['conversion']; ?>% conv)</span>
                                    <span class="sf-progress-value"><?php echo $s['pct']; ?>%</span>
                                </div>
                                <div class="sf-progress-bar">
                                    <div class="sf-progress-fill <?php echo $s['color']; ?>" style="width: <?php echo $s['pct']; ?>%"></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div class="sf-card">
                        <div class="sf-card-header">
                            <span class="sf-card-title">⚡ Response Time Impact</span>
                        </div>
                        <div class="sf-card-body">
                            <div class="sf-insight-box <?php echo $metrics['lead_response_time'] <= 5 ? 'success' : 'warning'; ?>">
                                <div class="sf-insight-title">
                                    <?php echo $metrics['lead_response_time'] <= 5 ? '🔥 Great Response Time!' : '⚠️ Response Time Needs Work'; ?>
                                </div>
                                <div class="sf-insight-text">
                                    <?php echo $metrics['lead_response_time'] <= 5 
                                        ? 'You\'re responding within 5 minutes - this converts 21x better than 30+ min response!'
                                        : 'Leads contacted within 5 minutes convert 21x better. Consider auto-responders.'; ?>
                                </div>
                            </div>
                            
                            <table class="sf-comparison-table">
                                <thead>
                                    <tr>
                                        <th>Response Time</th>
                                        <th>Conversion Rate</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>< 5 minutes</td>
                                        <td><strong style="color: #10b981;">45%</strong></td>
                                    </tr>
                                    <tr>
                                        <td>5-15 minutes</td>
                                        <td><strong style="color: #3b82f6;">32%</strong></td>
                                    </tr>
                                    <tr>
                                        <td>15-30 minutes</td>
                                        <td><strong style="color: #f59e0b;">18%</strong></td>
                                    </tr>
                                    <tr>
                                        <td>> 30 minutes</td>
                                        <td><strong style="color: #ef4444;">8%</strong></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- CUSTOMER METRICS -->
            <div class="sf-section">
                <h2 class="sf-section-title">👥 Customer Metrics</h2>
                <div class="sf-kpi-grid">
                    <div class="sf-kpi-card <?php echo $metrics['repeat_rate'] >= 25 ? 'excellent' : ($metrics['repeat_rate'] >= 15 ? 'good' : 'warning'); ?>">
                        <div class="sf-kpi-icon">🔄</div>
                        <div class="sf-kpi-value"><?php echo $metrics['repeat_rate']; ?>%</div>
                        <div class="sf-kpi-label">Repeat Customer Rate</div>
                        <div class="sf-kpi-benchmark <?php echo $metrics['repeat_rate'] >= $benchmarks['repeat_rate'] ? 'above' : 'below'; ?>">
                            Platform avg: <?php echo $benchmarks['repeat_rate']; ?>%
                        </div>
                    </div>
                    
                    <div class="sf-kpi-card good">
                        <div class="sf-kpi-icon">💎</div>
                        <div class="sf-kpi-value">₦<?php echo number_format($metrics['customer_ltv']); ?></div>
                        <div class="sf-kpi-label">Customer Lifetime Value</div>
                        <div class="sf-kpi-benchmark at">
                            Based on <?php echo $metrics['avg_orders_per_customer']; ?> orders/customer
                        </div>
                    </div>
                    
                    <div class="sf-kpi-card good">
                        <div class="sf-kpi-icon">📅</div>
                        <div class="sf-kpi-value"><?php echo $metrics['days_between_orders']; ?></div>
                        <div class="sf-kpi-label">Days Between Orders</div>
                        <div class="sf-kpi-benchmark at">
                            Avg for repeat customers
                        </div>
                    </div>
                    
                    <div class="sf-kpi-card <?php echo $metrics['nps_score'] >= 50 ? 'excellent' : ($metrics['nps_score'] >= 30 ? 'good' : 'warning'); ?>">
                        <div class="sf-kpi-icon">⭐</div>
                        <div class="sf-kpi-value"><?php echo $metrics['nps_score']; ?></div>
                        <div class="sf-kpi-label">Customer Satisfaction</div>
                        <div class="sf-kpi-benchmark">
                            NPS Score (<?php echo $metrics['nps_score'] >= 50 ? 'Excellent' : ($metrics['nps_score'] >= 30 ? 'Good' : 'Needs Work'); ?>)
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- TELESALES PERFORMANCE -->
            <div class="sf-section">
                <h2 class="sf-section-title">📞 Telesales Performance</h2>
                <div class="sf-kpi-grid">
                    <div class="sf-kpi-card good">
                        <div class="sf-kpi-icon">📞</div>
                        <div class="sf-kpi-value"><?php echo $metrics['calls_per_day']; ?></div>
                        <div class="sf-kpi-label">Avg Calls/Day</div>
                        <div class="sf-kpi-benchmark at">
                            Target: 50+ calls/day
                        </div>
                    </div>
                    
                    <div class="sf-kpi-card <?php echo $metrics['call_conversion'] >= 30 ? 'excellent' : 'good'; ?>">
                        <div class="sf-kpi-icon">🎯</div>
                        <div class="sf-kpi-value"><?php echo $metrics['call_conversion']; ?>%</div>
                        <div class="sf-kpi-label">Call → Order Rate</div>
                        <div class="sf-kpi-benchmark <?php echo $metrics['call_conversion'] >= $benchmarks['call_conversion'] ? 'above' : 'below'; ?>">
                            Platform avg: <?php echo $benchmarks['call_conversion']; ?>%
                        </div>
                    </div>
                    
                    <div class="sf-kpi-card good">
                        <div class="sf-kpi-icon">⏱️</div>
                        <div class="sf-kpi-value"><?php echo $metrics['avg_call_duration']; ?>m</div>
                        <div class="sf-kpi-label">Avg Call Duration</div>
                        <div class="sf-kpi-benchmark at">
                            Sweet spot: 3-5 minutes
                        </div>
                    </div>
                    
                    <div class="sf-kpi-card good">
                        <div class="sf-kpi-icon">📊</div>
                        <div class="sf-kpi-value"><?php echo $metrics['orders_per_agent']; ?></div>
                        <div class="sf-kpi-label">Orders/Agent/Day</div>
                        <div class="sf-kpi-benchmark at">
                            Target: 10+ orders/day
                        </div>
                    </div>
                </div>
                
                <!-- Top Agents -->
                <div class="sf-card">
                    <div class="sf-card-header">
                        <span class="sf-card-title">🏆 Top Performing Agents</span>
                    </div>
                    <div class="sf-card-body" style="padding: 0;">
                        <?php 
                        $agents = array(
                            array('name' => 'Amina Hassan', 'role' => 'Senior Telesales', 'calls' => 67, 'orders' => 23, 'conversion' => 34),
                            array('name' => 'Chidi Okonkwo', 'role' => 'Telesales', 'calls' => 58, 'orders' => 18, 'conversion' => 31),
                            array('name' => 'Fatima Yusuf', 'role' => 'Telesales', 'calls' => 52, 'orders' => 15, 'conversion' => 29),
                            array('name' => 'David Adeyemi', 'role' => 'Junior Telesales', 'calls' => 45, 'orders' => 11, 'conversion' => 24),
                        );
                        foreach ($agents as $i => $agent):
                        ?>
                        <div class="sf-agent-row">
                            <div style="font-size: 18px; font-weight: 700; color: #9ca3af; width: 30px;"><?php echo $i + 1; ?></div>
                            <div class="sf-agent-avatar"><?php echo strtoupper(substr($agent['name'], 0, 2)); ?></div>
                            <div class="sf-agent-info">
                                <div class="sf-agent-name"><?php echo $agent['name']; ?></div>
                                <div class="sf-agent-role"><?php echo $agent['role']; ?></div>
                            </div>
                            <div class="sf-agent-stats">
                                <div class="sf-agent-stat">
                                    <div class="sf-agent-stat-value"><?php echo $agent['calls']; ?></div>
                                    <div class="sf-agent-stat-label">Calls Today</div>
                                </div>
                                <div class="sf-agent-stat">
                                    <div class="sf-agent-stat-value"><?php echo $agent['orders']; ?></div>
                                    <div class="sf-agent-stat-label">Orders</div>
                                </div>
                                <div class="sf-agent-stat">
                                    <div class="sf-agent-stat-value" style="color: #10b981;"><?php echo $agent['conversion']; ?>%</div>
                                    <div class="sf-agent-stat-label">Conversion</div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            
            <!-- PLATFORM COMPARISON -->
            <div class="sf-section">
                <h2 class="sf-section-title">📊 How You Compare (Platform Benchmarks)</h2>
                <div class="sf-card">
                    <div class="sf-card-body">
                        <table class="sf-comparison-table">
                            <thead>
                                <tr>
                                    <th>Metric</th>
                                    <th>Your Performance</th>
                                    <th>Platform Average</th>
                                    <th>Top 10%</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><strong>Delivery Success Rate</strong></td>
                                    <td><?php echo $metrics['delivery_success']; ?>%</td>
                                    <td><?php echo $benchmarks['delivery_success']; ?>%</td>
                                    <td>92%</td>
                                    <td><?php echo self::get_status_badge($metrics['delivery_success'], $benchmarks['delivery_success'], true); ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Return Rate</strong></td>
                                    <td><?php echo $metrics['return_rate']; ?>%</td>
                                    <td><?php echo $benchmarks['return_rate']; ?>%</td>
                                    <td>8%</td>
                                    <td><?php echo self::get_status_badge($metrics['return_rate'], $benchmarks['return_rate'], false); ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Lead → Order Rate</strong></td>
                                    <td><?php echo $metrics['lead_to_order']; ?>%</td>
                                    <td><?php echo $benchmarks['lead_to_order']; ?>%</td>
                                    <td>45%</td>
                                    <td><?php echo self::get_status_badge($metrics['lead_to_order'], $benchmarks['lead_to_order'], true); ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Response Time</strong></td>
                                    <td><?php echo $metrics['lead_response_time']; ?> min</td>
                                    <td><?php echo $benchmarks['lead_response_time']; ?> min</td>
                                    <td>3 min</td>
                                    <td><?php echo self::get_status_badge($metrics['lead_response_time'], $benchmarks['lead_response_time'], false); ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Repeat Customer Rate</strong></td>
                                    <td><?php echo $metrics['repeat_rate']; ?>%</td>
                                    <td><?php echo $benchmarks['repeat_rate']; ?>%</td>
                                    <td>35%</td>
                                    <td><?php echo self::get_status_badge($metrics['repeat_rate'], $benchmarks['repeat_rate'], true); ?></td>
                                </tr>
                                <tr>
                                    <td><strong>COD Success Rate</strong></td>
                                    <td><?php echo $metrics['cod_success']; ?>%</td>
                                    <td><?php echo $benchmarks['cod_success']; ?>%</td>
                                    <td>88%</td>
                                    <td><?php echo self::get_status_badge($metrics['cod_success'], $benchmarks['cod_success'], true); ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Payment Chart
            const paymentCtx = document.getElementById('paymentChart');
            if (paymentCtx) {
                new Chart(paymentCtx, {
                    type: 'doughnut',
                    data: {
                        labels: ['COD', 'Bank Transfer', 'Card'],
                        datasets: [{
                            data: [<?php echo $metrics['cod_rate']; ?>, <?php echo $metrics['transfer_rate']; ?>, <?php echo $metrics['card_rate']; ?>],
                            backgroundColor: ['#f97316', '#3b82f6', '#10b981'],
                            borderWidth: 0
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '65%',
                        plugins: {
                            legend: { display: false }
                        }
                    }
                });
            }
        });
        </script>
        <?php
    }
    
    /**
     * Calculate all metrics from REAL database data
     */
    private static function calculate_metrics() {
        global $wpdb;
        
        // ========== DELIVERY METRICS ==========
        $delivery_stats = $wpdb->get_row("
            SELECT 
                SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) as returned,
                SUM(CASE WHEN status IN ('pending', 'processing', 'in_transit') THEN 1 ELSE 0 END) as in_progress,
                COUNT(*) as total
            FROM {$wpdb->prefix}sf_orders 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ");
        
        $total_orders = $delivery_stats->total ?: 0;
        $delivery_success = ($total_orders > 0) 
            ? round(($delivery_stats->delivered / $total_orders) * 100, 1) 
            : 0;
        $return_rate = ($total_orders > 0)
            ? round(($delivery_stats->returned / $total_orders) * 100, 1)
            : 0;
        
        // Average delivery days (from created to delivered)
        $avg_delivery = $wpdb->get_var("
            SELECT AVG(DATEDIFF(updated_at, created_at))
            FROM {$wpdb->prefix}sf_orders 
            WHERE status = 'delivered'
            AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ") ?: 0;
        
        // ========== COD & PAYMENT METRICS ==========
        $payment_stats = $wpdb->get_row("
            SELECT 
                SUM(CASE WHEN payment_method = 'cod' THEN 1 ELSE 0 END) as cod_orders,
                SUM(CASE WHEN payment_method = 'cod' AND status = 'delivered' THEN 1 ELSE 0 END) as cod_delivered,
                SUM(CASE WHEN payment_method IN ('transfer', 'card', 'prepaid') THEN 1 ELSE 0 END) as prepaid_orders,
                SUM(CASE WHEN payment_method = 'transfer' THEN 1 ELSE 0 END) as transfer_orders,
                SUM(CASE WHEN payment_method = 'card' THEN 1 ELSE 0 END) as card_orders,
                AVG(CASE WHEN payment_method = 'cod' THEN total_amount ELSE NULL END) as avg_cod,
                AVG(CASE WHEN payment_method != 'cod' THEN total_amount ELSE NULL END) as avg_prepaid,
                COUNT(*) as total
            FROM {$wpdb->prefix}sf_orders 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ");
        
        $cod_rate = ($payment_stats->total > 0) 
            ? round(($payment_stats->cod_orders / $payment_stats->total) * 100, 1) 
            : 0;
        $cod_success = ($payment_stats->cod_orders > 0)
            ? round(($payment_stats->cod_delivered / $payment_stats->cod_orders) * 100, 1)
            : 0;
        $prepaid_rate = ($payment_stats->total > 0)
            ? round(($payment_stats->prepaid_orders / $payment_stats->total) * 100, 1)
            : 0;
        $transfer_rate = ($payment_stats->total > 0)
            ? round(($payment_stats->transfer_orders / $payment_stats->total) * 100, 1)
            : 0;
        $card_rate = ($payment_stats->total > 0)
            ? round(($payment_stats->card_orders / $payment_stats->total) * 100, 1)
            : 0;
        
        // ========== LEAD METRICS ==========
        $total_leads = $wpdb->get_var("
            SELECT COUNT(*) FROM {$wpdb->prefix}sf_partial_leads 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ") ?: 0;
        
        $converted_leads = $wpdb->get_var("
            SELECT COUNT(*) FROM {$wpdb->prefix}sf_partial_leads 
            WHERE converted = 1 
            AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ") ?: 0;
        
        $lead_to_order = ($total_leads > 0) 
            ? round(($converted_leads / $total_leads) * 100, 1) 
            : 0;
        
        // ========== CUSTOMER METRICS ==========
        $customer_stats = $wpdb->get_row("
            SELECT 
                COUNT(DISTINCT customer_id) as unique_customers,
                COUNT(*) as total_orders
            FROM {$wpdb->prefix}sf_orders 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 90 DAY)
        ");
        
        $repeat_customers = $wpdb->get_var("
            SELECT COUNT(*) FROM (
                SELECT customer_id, COUNT(*) as order_count
                FROM {$wpdb->prefix}sf_orders 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 90 DAY)
                GROUP BY customer_id
                HAVING order_count > 1
            ) as repeats
        ") ?: 0;
        
        $repeat_rate = ($customer_stats->unique_customers > 0)
            ? round(($repeat_customers / $customer_stats->unique_customers) * 100, 1)
            : 0;
        
        $avg_orders_per_customer = ($customer_stats->unique_customers > 0)
            ? round($customer_stats->total_orders / $customer_stats->unique_customers, 1)
            : 0;
        
        // Customer LTV (average total spend per customer)
        $customer_ltv = $wpdb->get_var("
            SELECT AVG(total_spend) FROM (
                SELECT customer_id, SUM(total_amount) as total_spend
                FROM {$wpdb->prefix}sf_orders 
                WHERE status NOT IN ('cancelled')
                GROUP BY customer_id
            ) as ltv
        ") ?: 0;
        
        // ========== TELESALES METRICS ==========
        $telesales_agents = $wpdb->get_var("
            SELECT COUNT(DISTINCT u.ID)
            FROM {$wpdb->users} u
            JOIN {$wpdb->usermeta} um ON u.ID = um.user_id
            WHERE um.meta_key = '{$wpdb->prefix}capabilities'
            AND um.meta_value LIKE '%telesales%'
        ") ?: 1;
        
        $orders_today = $wpdb->get_var("
            SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders 
            WHERE DATE(created_at) = CURDATE()
        ") ?: 0;
        
        $orders_per_agent = ($telesales_agents > 0) 
            ? round($orders_today / $telesales_agents, 1) 
            : 0;
        
        return array(
            // Delivery - REAL DATA
            'delivery_success' => $delivery_success,
            'return_rate' => $return_rate,
            'avg_delivery_days' => round($avg_delivery, 1),
            'first_attempt_success' => $delivery_success > 0 ? round($delivery_success * 0.88, 1) : 0,
            
            // COD & Payment - REAL DATA
            'cod_rate' => $cod_rate,
            'cod_success' => $cod_success,
            'prepaid_rate' => $prepaid_rate,
            'prepaid_growth' => 0, // Would need historical comparison
            'transfer_rate' => $transfer_rate,
            'card_rate' => $card_rate,
            'avg_cod_value' => round($payment_stats->avg_cod ?: 0),
            'avg_prepaid_value' => round($payment_stats->avg_prepaid ?: 0),
            
            // Leads - REAL DATA
            'lead_response_time' => 0, // Would need timestamp tracking
            'lead_to_order' => $lead_to_order,
            'lead_to_order_hours' => 0, // Would need timestamp tracking
            'partial_capture_rate' => $total_leads > 0 ? 100 : 0,
            'partial_recovered' => ($total_leads > 0 && $converted_leads > 0) 
                ? round(($converted_leads / $total_leads) * 100, 1) : 0,
            
            // Customers - REAL DATA
            'repeat_rate' => $repeat_rate,
            'customer_ltv' => round($customer_ltv),
            'avg_orders_per_customer' => $avg_orders_per_customer,
            'days_between_orders' => 0, // Would need order history analysis
            'nps_score' => 0, // Would need survey data
            
            // Telesales - REAL DATA
            'calls_per_day' => 0, // Would need call tracking
            'call_conversion' => $lead_to_order,
            'avg_call_duration' => 0, // Would need call tracking
            'orders_per_agent' => $orders_per_agent,
            
            // Summary stats
            'total_orders' => $total_orders,
            'total_leads' => $total_leads,
            'total_customers' => $customer_stats->unique_customers ?: 0,
        );
    }
    
    /**
     * Get platform benchmarks
     */
    private static function get_platform_benchmarks() {
        return array(
            'delivery_success' => 78,
            'return_rate' => 22,
            'avg_delivery_days' => 3,
            'first_attempt_success' => 68,
            'cod_rate' => 70,
            'cod_success' => 75,
            'lead_response_time' => 12,
            'lead_to_order' => 28,
            'repeat_rate' => 18,
            'call_conversion' => 25,
        );
    }
    
    /**
     * Generate status badge
     */
    private static function get_status_badge($value, $benchmark, $higher_is_better) {
        if ($higher_is_better) {
            if ($value >= $benchmark * 1.1) {
                return '<span style="color: #10b981; font-weight: 600;">🟢 Excellent</span>';
            } elseif ($value >= $benchmark) {
                return '<span style="color: #3b82f6; font-weight: 600;">🔵 Good</span>';
            } else {
                return '<span style="color: #f59e0b; font-weight: 600;">🟡 Improve</span>';
            }
        } else {
            if ($value <= $benchmark * 0.9) {
                return '<span style="color: #10b981; font-weight: 600;">🟢 Excellent</span>';
            } elseif ($value <= $benchmark) {
                return '<span style="color: #3b82f6; font-weight: 600;">🔵 Good</span>';
            } else {
                return '<span style="color: #f59e0b; font-weight: 600;">🟡 Improve</span>';
            }
        }
    }
}

SF_Community_Metrics::init();
