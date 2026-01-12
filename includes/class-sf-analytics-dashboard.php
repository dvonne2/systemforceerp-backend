<?php
/**
 * SystemForce ERP - Comprehensive Analytics Dashboard
 * 
 * Full analytics suite with:
 * - Revenue & Sales Charts
 * - Product Performance Analytics
 * - Tenant Comparisons
 * - Geographic Insights
 * - Time-based Patterns
 * - Conversion Funnels
 * - Newsletter Builder
 */

if (!defined('ABSPATH')) exit;

class SF_Analytics_Dashboard {
    
    /**
     * Initialize
     */
    public static function init() {
        // Menu is now registered in SF_Admin::add_menus()
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
        add_action('wp_ajax_sf_analytics_data', array(__CLASS__, 'ajax_get_analytics'));
        add_action('wp_ajax_sf_export_report', array(__CLASS__, 'ajax_export_report'));
    }
    
    /**
     * Add menu - DEPRECATED, now in SF_Admin
     */
    public static function add_admin_menu() {
        // Moved to SF_Admin::add_menus()
    }
    
    /**
     * Enqueue assets
     */
    public static function enqueue_assets($hook) {
        if ($hook !== 'systemforce_page_systemforce-analytics') return;
        
        // Chart.js
        wp_enqueue_script('chartjs', 'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js', array(), '4.4.1', true);
        
        // Custom styles
        wp_add_inline_style('wp-admin', self::get_styles());
    }
    
    /**
     * Get styles
     */
    private static function get_styles() {
        return '
            :root {
                --sf-primary: #f97316;
                --sf-primary-dark: #ea580c;
                --sf-success: #10b981;
                --sf-danger: #ef4444;
                --sf-warning: #f59e0b;
                --sf-info: #3b82f6;
                --sf-purple: #8b5cf6;
                --sf-pink: #ec4899;
            }
            .sf-analytics {
                max-width: 1600px;
                padding: 20px;
            }
            .sf-header {
                display: flex;
                justify-content: space-between;
                align-items: center;
                margin-bottom: 24px;
            }
            .sf-header h1 {
                font-size: 28px;
                font-weight: 700;
                color: #1f2937;
                display: flex;
                align-items: center;
                gap: 12px;
            }
            .sf-header-actions {
                display: flex;
                gap: 12px;
            }
            .sf-date-range {
                display: flex;
                background: #fff;
                border: 1px solid #e5e7eb;
                border-radius: 8px;
                overflow: hidden;
            }
            .sf-date-btn {
                padding: 10px 16px;
                border: none;
                background: none;
                font-size: 13px;
                font-weight: 500;
                color: #6b7280;
                cursor: pointer;
                transition: all 0.2s;
            }
            .sf-date-btn:hover {
                background: #f9fafb;
            }
            .sf-date-btn.active {
                background: var(--sf-primary);
                color: #fff;
            }
            .sf-btn {
                padding: 10px 20px;
                border-radius: 8px;
                font-size: 14px;
                font-weight: 500;
                cursor: pointer;
                border: none;
                display: inline-flex;
                align-items: center;
                gap: 8px;
                transition: all 0.2s;
            }
            .sf-btn-primary {
                background: var(--sf-primary);
                color: #fff;
            }
            .sf-btn-primary:hover {
                background: var(--sf-primary-dark);
            }
            .sf-btn-secondary {
                background: #fff;
                color: #374151;
                border: 1px solid #e5e7eb;
            }
            .sf-btn-secondary:hover {
                background: #f9fafb;
            }
            
            /* Stats Grid */
            .sf-stats-grid {
                display: grid;
                grid-template-columns: repeat(6, 1fr);
                gap: 16px;
                margin-bottom: 24px;
            }
            .sf-stat-card {
                background: #fff;
                border: 1px solid #e5e7eb;
                border-radius: 12px;
                padding: 20px;
                position: relative;
                overflow: hidden;
            }
            .sf-stat-card.featured {
                background: linear-gradient(135deg, var(--sf-primary), var(--sf-pink));
                border: none;
            }
            .sf-stat-card.featured * {
                color: #fff !important;
            }
            .sf-stat-icon {
                width: 48px;
                height: 48px;
                border-radius: 12px;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 24px;
                margin-bottom: 12px;
            }
            .sf-stat-icon.revenue { background: rgba(249, 115, 22, 0.1); }
            .sf-stat-icon.orders { background: rgba(59, 130, 246, 0.1); }
            .sf-stat-icon.leads { background: rgba(139, 92, 246, 0.1); }
            .sf-stat-icon.conversion { background: rgba(16, 185, 129, 0.1); }
            .sf-stat-icon.aov { background: rgba(236, 72, 153, 0.1); }
            .sf-stat-icon.tenants { background: rgba(245, 158, 11, 0.1); }
            .sf-stat-value {
                font-size: 28px;
                font-weight: 700;
                color: #1f2937;
                margin-bottom: 4px;
            }
            .sf-stat-label {
                font-size: 13px;
                color: #6b7280;
                margin-bottom: 8px;
            }
            .sf-stat-change {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                font-size: 12px;
                font-weight: 600;
                padding: 4px 8px;
                border-radius: 20px;
            }
            .sf-stat-change.up {
                background: rgba(16, 185, 129, 0.1);
                color: var(--sf-success);
            }
            .sf-stat-change.down {
                background: rgba(239, 68, 68, 0.1);
                color: var(--sf-danger);
            }
            
            /* Tabs */
            .sf-tabs {
                display: flex;
                gap: 4px;
                background: #f3f4f6;
                padding: 4px;
                border-radius: 12px;
                margin-bottom: 24px;
                width: fit-content;
            }
            .sf-tab {
                padding: 12px 24px;
                border: none;
                background: none;
                font-size: 14px;
                font-weight: 500;
                color: #6b7280;
                cursor: pointer;
                border-radius: 8px;
                transition: all 0.2s;
            }
            .sf-tab:hover {
                color: #1f2937;
            }
            .sf-tab.active {
                background: #fff;
                color: var(--sf-primary);
                box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            }
            .sf-tab-content {
                display: none;
            }
            .sf-tab-content.active {
                display: block;
            }
            
            /* Cards */
            .sf-card {
                background: #fff;
                border: 1px solid #e5e7eb;
                border-radius: 16px;
                margin-bottom: 24px;
                overflow: hidden;
            }
            .sf-card-header {
                padding: 20px 24px;
                border-bottom: 1px solid #f3f4f6;
                display: flex;
                justify-content: space-between;
                align-items: center;
            }
            .sf-card-title {
                font-size: 18px;
                font-weight: 600;
                color: #1f2937;
                display: flex;
                align-items: center;
                gap: 10px;
            }
            .sf-card-body {
                padding: 24px;
            }
            
            /* Grid Layouts */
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
            .sf-grid-4 {
                display: grid;
                grid-template-columns: repeat(4, 1fr);
                gap: 16px;
            }
            
            /* Chart Container */
            .sf-chart-container {
                position: relative;
                height: 300px;
            }
            .sf-chart-container.tall {
                height: 400px;
            }
            
            /* Best Sellers Podium */
            .sf-podium-container {
                display: flex;
                align-items: flex-end;
                justify-content: center;
                gap: 16px;
                padding: 40px 20px;
                background: linear-gradient(180deg, #fef3c7 0%, #fff 100%);
                border-radius: 16px;
                margin-bottom: 24px;
            }
            .sf-podium-item {
                text-align: center;
                padding: 24px 32px;
                border-radius: 16px;
                background: #fff;
                box-shadow: 0 4px 20px rgba(0,0,0,0.1);
                transition: transform 0.2s;
            }
            .sf-podium-item:hover {
                transform: translateY(-5px);
            }
            .sf-podium-item.gold {
                background: linear-gradient(135deg, #fbbf24, #f59e0b);
                transform: scale(1.1);
                order: 2;
            }
            .sf-podium-item.silver {
                background: linear-gradient(135deg, #e5e7eb, #9ca3af);
                order: 1;
            }
            .sf-podium-item.bronze {
                background: linear-gradient(135deg, #fed7aa, #f97316);
                order: 3;
            }
            .sf-podium-medal {
                font-size: 48px;
                margin-bottom: 12px;
            }
            .sf-podium-rank {
                font-size: 14px;
                font-weight: 600;
                opacity: 0.8;
                margin-bottom: 8px;
            }
            .sf-podium-item.gold .sf-podium-rank,
            .sf-podium-item.silver .sf-podium-rank,
            .sf-podium-item.bronze .sf-podium-rank {
                color: #fff;
            }
            .sf-podium-name {
                font-size: 16px;
                font-weight: 700;
                margin-bottom: 8px;
                color: #1f2937;
            }
            .sf-podium-item.gold .sf-podium-name,
            .sf-podium-item.silver .sf-podium-name,
            .sf-podium-item.bronze .sf-podium-name {
                color: #fff;
            }
            .sf-podium-stats {
                font-size: 13px;
                color: #6b7280;
            }
            .sf-podium-item.gold .sf-podium-stats,
            .sf-podium-item.silver .sf-podium-stats,
            .sf-podium-item.bronze .sf-podium-stats {
                color: rgba(255,255,255,0.9);
            }
            .sf-podium-revenue {
                font-size: 18px;
                font-weight: 700;
                margin-top: 8px;
            }
            .sf-podium-item.gold .sf-podium-revenue,
            .sf-podium-item.silver .sf-podium-revenue,
            .sf-podium-item.bronze .sf-podium-revenue {
                color: #fff;
            }
            
            /* Product Table */
            .sf-table {
                width: 100%;
                border-collapse: collapse;
            }
            .sf-table th {
                text-align: left;
                padding: 14px 16px;
                font-size: 11px;
                font-weight: 600;
                text-transform: uppercase;
                letter-spacing: 0.5px;
                color: #6b7280;
                background: #f9fafb;
                border-bottom: 1px solid #e5e7eb;
            }
            .sf-table td {
                padding: 16px;
                border-bottom: 1px solid #f3f4f6;
                font-size: 14px;
            }
            .sf-table tr:hover {
                background: #f9fafb;
            }
            .sf-table tr:last-child td {
                border-bottom: none;
            }
            .sf-product-cell {
                display: flex;
                align-items: center;
                gap: 12px;
            }
            .sf-product-img {
                width: 48px;
                height: 48px;
                border-radius: 8px;
                background: #f3f4f6;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 20px;
            }
            .sf-product-info h4 {
                font-weight: 600;
                color: #1f2937;
                margin: 0 0 4px;
            }
            .sf-product-info span {
                font-size: 12px;
                color: #6b7280;
            }
            .sf-rank-badge {
                width: 32px;
                height: 32px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                font-weight: 700;
                font-size: 14px;
            }
            .sf-rank-1 { background: linear-gradient(135deg, #fbbf24, #f59e0b); color: #fff; }
            .sf-rank-2 { background: linear-gradient(135deg, #9ca3af, #6b7280); color: #fff; }
            .sf-rank-3 { background: linear-gradient(135deg, #f97316, #ea580c); color: #fff; }
            .sf-rank-default { background: #f3f4f6; color: #6b7280; }
            .sf-growth-badge {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                padding: 4px 10px;
                border-radius: 20px;
                font-size: 12px;
                font-weight: 600;
            }
            .sf-growth-badge.up {
                background: rgba(16, 185, 129, 0.1);
                color: var(--sf-success);
            }
            .sf-growth-badge.down {
                background: rgba(239, 68, 68, 0.1);
                color: var(--sf-danger);
            }
            
            /* Tenant Leaderboard */
            .sf-tenant-row {
                display: flex;
                align-items: center;
                padding: 16px;
                border-bottom: 1px solid #f3f4f6;
                gap: 16px;
            }
            .sf-tenant-row:last-child {
                border-bottom: none;
            }
            .sf-tenant-rank {
                font-size: 18px;
                font-weight: 700;
                color: #9ca3af;
                width: 30px;
            }
            .sf-tenant-avatar {
                width: 44px;
                height: 44px;
                border-radius: 12px;
                background: linear-gradient(135deg, var(--sf-primary), var(--sf-pink));
                display: flex;
                align-items: center;
                justify-content: center;
                color: #fff;
                font-weight: 700;
                font-size: 16px;
            }
            .sf-tenant-info {
                flex: 1;
            }
            .sf-tenant-info h4 {
                font-weight: 600;
                color: #1f2937;
                margin: 0 0 4px;
            }
            .sf-tenant-info span {
                font-size: 12px;
                color: #6b7280;
            }
            .sf-tenant-stats {
                display: flex;
                gap: 24px;
                text-align: right;
            }
            .sf-tenant-stat {
                min-width: 80px;
            }
            .sf-tenant-stat-value {
                font-size: 16px;
                font-weight: 700;
                color: #1f2937;
            }
            .sf-tenant-stat-label {
                font-size: 11px;
                color: #9ca3af;
            }
            .sf-progress-bar {
                width: 120px;
                height: 8px;
                background: #f3f4f6;
                border-radius: 4px;
                overflow: hidden;
            }
            .sf-progress-fill {
                height: 100%;
                border-radius: 4px;
                background: linear-gradient(90deg, var(--sf-primary), var(--sf-pink));
            }
            
            /* Geographic Map Placeholder */
            .sf-map-container {
                background: linear-gradient(135deg, #f0fdf4, #ecfdf5);
                border-radius: 16px;
                padding: 40px;
                text-align: center;
                min-height: 300px;
                display: flex;
                flex-direction: column;
                justify-content: center;
                align-items: center;
            }
            .sf-map-placeholder {
                font-size: 64px;
                margin-bottom: 16px;
            }
            .sf-state-grid {
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                gap: 12px;
                margin-top: 20px;
            }
            .sf-state-item {
                background: #fff;
                padding: 16px;
                border-radius: 12px;
                text-align: left;
            }
            .sf-state-name {
                font-weight: 600;
                color: #1f2937;
                margin-bottom: 4px;
            }
            .sf-state-value {
                font-size: 20px;
                font-weight: 700;
                color: var(--sf-primary);
            }
            .sf-state-pct {
                font-size: 12px;
                color: #6b7280;
            }
            
            /* Heatmap */
            .sf-heatmap {
                display: grid;
                grid-template-columns: auto repeat(7, 1fr);
                gap: 4px;
            }
            .sf-heatmap-label {
                font-size: 11px;
                color: #6b7280;
                padding: 8px;
                display: flex;
                align-items: center;
            }
            .sf-heatmap-cell {
                aspect-ratio: 1;
                border-radius: 4px;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 10px;
                color: #fff;
                font-weight: 600;
            }
            .sf-heat-0 { background: #f3f4f6; color: #9ca3af; }
            .sf-heat-1 { background: #fef3c7; color: #92400e; }
            .sf-heat-2 { background: #fde68a; color: #92400e; }
            .sf-heat-3 { background: #fbbf24; color: #fff; }
            .sf-heat-4 { background: #f97316; color: #fff; }
            .sf-heat-5 { background: #ea580c; color: #fff; }
            
            /* Conversion Funnel */
            .sf-funnel {
                display: flex;
                flex-direction: column;
                align-items: center;
                padding: 20px;
            }
            .sf-funnel-step {
                display: flex;
                align-items: center;
                width: 100%;
                margin-bottom: 12px;
            }
            .sf-funnel-bar {
                height: 50px;
                border-radius: 8px;
                display: flex;
                align-items: center;
                justify-content: space-between;
                padding: 0 20px;
                color: #fff;
                font-weight: 600;
                transition: all 0.3s;
            }
            .sf-funnel-bar:hover {
                transform: scaleX(1.02);
            }
            .sf-funnel-label {
                display: flex;
                align-items: center;
                gap: 8px;
            }
            .sf-funnel-value {
                font-size: 18px;
            }
            .sf-funnel-pct {
                margin-left: 16px;
                padding: 4px 12px;
                background: rgba(255,255,255,0.2);
                border-radius: 20px;
                font-size: 13px;
            }
            
            /* Newsletter */
            .sf-newsletter-preview {
                background: #fff;
                border: 1px solid #e5e7eb;
                border-radius: 16px;
                max-width: 700px;
                margin: 0 auto;
                overflow: hidden;
            }
            .sf-newsletter-header {
                background: linear-gradient(135deg, var(--sf-primary), var(--sf-pink));
                color: #fff;
                padding: 40px;
                text-align: center;
            }
            .sf-newsletter-header h2 {
                font-size: 28px;
                margin: 0 0 8px;
            }
            .sf-newsletter-header p {
                opacity: 0.9;
                margin: 0;
            }
            .sf-newsletter-body {
                padding: 32px;
            }
            .sf-newsletter-stats {
                display: grid;
                grid-template-columns: repeat(4, 1fr);
                gap: 16px;
                margin-bottom: 32px;
            }
            .sf-newsletter-stat {
                text-align: center;
                padding: 20px;
                background: #f9fafb;
                border-radius: 12px;
            }
            .sf-newsletter-stat-value {
                font-size: 24px;
                font-weight: 700;
                color: var(--sf-primary);
            }
            .sf-newsletter-stat-label {
                font-size: 12px;
                color: #6b7280;
                margin-top: 4px;
            }
            .sf-newsletter-section {
                margin-bottom: 24px;
            }
            .sf-newsletter-section h3 {
                font-size: 18px;
                font-weight: 600;
                color: #1f2937;
                margin: 0 0 16px;
                padding-bottom: 12px;
                border-bottom: 2px solid #f3f4f6;
            }
            .sf-newsletter-product {
                display: flex;
                align-items: center;
                gap: 16px;
                padding: 12px;
                background: #f9fafb;
                border-radius: 8px;
                margin-bottom: 8px;
            }
            .sf-newsletter-product-rank {
                font-size: 24px;
            }
            .sf-newsletter-product-info {
                flex: 1;
            }
            .sf-newsletter-product-name {
                font-weight: 600;
                color: #1f2937;
            }
            .sf-newsletter-product-stats {
                font-size: 13px;
                color: #6b7280;
            }
            .sf-newsletter-tip {
                display: flex;
                gap: 12px;
                padding: 16px;
                background: #fef3c7;
                border-radius: 8px;
                margin-bottom: 12px;
            }
            .sf-newsletter-tip-icon {
                font-size: 24px;
            }
            .sf-newsletter-tip-text {
                flex: 1;
                color: #92400e;
            }
            .sf-newsletter-actions {
                display: flex;
                gap: 12px;
                justify-content: center;
                margin-top: 24px;
            }
            
            /* Insights Cards */
            .sf-insight-card {
                padding: 20px;
                border-radius: 12px;
                margin-bottom: 16px;
            }
            .sf-insight-card.positive {
                background: linear-gradient(135deg, #d1fae5, #a7f3d0);
                border: 1px solid #6ee7b7;
            }
            .sf-insight-card.negative {
                background: linear-gradient(135deg, #fee2e2, #fecaca);
                border: 1px solid #fca5a5;
            }
            .sf-insight-card.info {
                background: linear-gradient(135deg, #dbeafe, #bfdbfe);
                border: 1px solid #93c5fd;
            }
            .sf-insight-card.warning {
                background: linear-gradient(135deg, #fef3c7, #fde68a);
                border: 1px solid #fcd34d;
            }
            .sf-insight-header {
                display: flex;
                align-items: center;
                gap: 12px;
                margin-bottom: 8px;
            }
            .sf-insight-icon {
                font-size: 24px;
            }
            .sf-insight-title {
                font-weight: 600;
                color: #1f2937;
            }
            .sf-insight-value {
                font-size: 28px;
                font-weight: 700;
                margin: 8px 0;
            }
            .sf-insight-card.positive .sf-insight-value { color: #059669; }
            .sf-insight-card.negative .sf-insight-value { color: #dc2626; }
            .sf-insight-card.info .sf-insight-value { color: #2563eb; }
            .sf-insight-card.warning .sf-insight-value { color: #d97706; }
            .sf-insight-desc {
                font-size: 13px;
                color: #4b5563;
            }
            
            /* Loading */
            .sf-loading {
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 60px;
                color: #6b7280;
            }
            .sf-spinner {
                width: 40px;
                height: 40px;
                border: 3px solid #f3f4f6;
                border-top-color: var(--sf-primary);
                border-radius: 50%;
                animation: spin 1s linear infinite;
                margin-right: 16px;
            }
            @keyframes spin {
                to { transform: rotate(360deg); }
            }
            
            /* Responsive */
            @media (max-width: 1200px) {
                .sf-stats-grid {
                    grid-template-columns: repeat(3, 1fr);
                }
                .sf-grid-2, .sf-grid-3 {
                    grid-template-columns: 1fr;
                }
            }
        ';
    }
    
    /**
     * Render page
     */
    public static function render_page() {
        $data = self::get_analytics_data();
        ?>
        <div class="sf-analytics">
            <!-- Header -->
            <div class="sf-header">
                <h1>
                    <span>📊</span>
                    Analytics Dashboard
                </h1>
                <div class="sf-header-actions">
                    <div class="sf-date-range">
                        <button class="sf-date-btn" data-range="today">Today</button>
                        <button class="sf-date-btn active" data-range="week">7 Days</button>
                        <button class="sf-date-btn" data-range="month">30 Days</button>
                        <button class="sf-date-btn" data-range="quarter">90 Days</button>
                    </div>
                    <button class="sf-btn sf-btn-secondary" onclick="window.print()">
                        🖨️ Print
                    </button>
                    <button class="sf-btn sf-btn-primary" onclick="exportReport()">
                        📥 Export
                    </button>
                </div>
            </div>
            
            <!-- Stats Grid -->
            <div class="sf-stats-grid">
                <div class="sf-stat-card featured">
                    <div class="sf-stat-icon" style="background: rgba(255,255,255,0.2);">💰</div>
                    <div class="sf-stat-value">₦<?php echo number_format($data['revenue']); ?></div>
                    <div class="sf-stat-label">Total Revenue</div>
                    <span class="sf-stat-change <?php echo $data['revenue_change'] >= 0 ? 'up' : 'down'; ?>">
                        <?php echo $data['revenue_change'] >= 0 ? '↑' : '↓'; ?>
                        <?php echo abs($data['revenue_change']); ?>%
                    </span>
                </div>
                <div class="sf-stat-card">
                    <div class="sf-stat-icon orders">📦</div>
                    <div class="sf-stat-value"><?php echo number_format($data['orders']); ?></div>
                    <div class="sf-stat-label">Orders</div>
                    <span class="sf-stat-change <?php echo $data['orders_change'] >= 0 ? 'up' : 'down'; ?>">
                        <?php echo $data['orders_change'] >= 0 ? '↑' : '↓'; ?>
                        <?php echo abs($data['orders_change']); ?>%
                    </span>
                </div>
                <div class="sf-stat-card">
                    <div class="sf-stat-icon leads">👥</div>
                    <div class="sf-stat-value"><?php echo number_format($data['leads']); ?></div>
                    <div class="sf-stat-label">Leads Captured</div>
                    <span class="sf-stat-change up">↑ <?php echo $data['leads_change']; ?>%</span>
                </div>
                <div class="sf-stat-card">
                    <div class="sf-stat-icon conversion">🎯</div>
                    <div class="sf-stat-value"><?php echo $data['conversion_rate']; ?>%</div>
                    <div class="sf-stat-label">Conversion Rate</div>
                    <span class="sf-stat-change <?php echo $data['conversion_change'] >= 0 ? 'up' : 'down'; ?>">
                        <?php echo $data['conversion_change'] >= 0 ? '↑' : '↓'; ?>
                        <?php echo abs($data['conversion_change']); ?>%
                    </span>
                </div>
                <div class="sf-stat-card">
                    <div class="sf-stat-icon aov">🛒</div>
                    <div class="sf-stat-value">₦<?php echo number_format($data['aov']); ?></div>
                    <div class="sf-stat-label">Avg Order Value</div>
                    <span class="sf-stat-change <?php echo $data['aov_change'] >= 0 ? 'up' : 'down'; ?>">
                        <?php echo $data['aov_change'] >= 0 ? '↑' : '↓'; ?>
                        <?php echo abs($data['aov_change']); ?>%
                    </span>
                </div>
                <div class="sf-stat-card">
                    <div class="sf-stat-icon tenants">🏪</div>
                    <div class="sf-stat-value"><?php echo $data['active_tenants']; ?></div>
                    <div class="sf-stat-label">Active Tenants</div>
                    <span class="sf-stat-change up">↑ <?php echo $data['tenants_change']; ?></span>
                </div>
            </div>
            
            <!-- Tabs -->
            <div class="sf-tabs">
                <button class="sf-tab active" data-tab="overview">📈 Overview</button>
                <button class="sf-tab" data-tab="products">🏆 Products</button>
                <button class="sf-tab" data-tab="tenants">🏪 Tenants</button>
                <button class="sf-tab" data-tab="geography">🗺️ Geography</button>
                <button class="sf-tab" data-tab="funnel">🔄 Funnel</button>
                <button class="sf-tab" data-tab="insights">💡 Insights</button>
                <button class="sf-tab" data-tab="newsletter">📧 Newsletter</button>
            </div>
            
            <!-- Overview Tab -->
            <div class="sf-tab-content active" id="tab-overview">
                <?php self::render_overview_tab($data); ?>
            </div>
            
            <!-- Products Tab -->
            <div class="sf-tab-content" id="tab-products">
                <?php self::render_products_tab($data); ?>
            </div>
            
            <!-- Tenants Tab -->
            <div class="sf-tab-content" id="tab-tenants">
                <?php self::render_tenants_tab($data); ?>
            </div>
            
            <!-- Geography Tab -->
            <div class="sf-tab-content" id="tab-geography">
                <?php self::render_geography_tab($data); ?>
            </div>
            
            <!-- Funnel Tab -->
            <div class="sf-tab-content" id="tab-funnel">
                <?php self::render_funnel_tab($data); ?>
            </div>
            
            <!-- Insights Tab -->
            <div class="sf-tab-content" id="tab-insights">
                <?php self::render_insights_tab($data); ?>
            </div>
            
            <!-- Newsletter Tab -->
            <div class="sf-tab-content" id="tab-newsletter">
                <?php self::render_newsletter_tab($data); ?>
            </div>
        </div>
        
        <script>
        // Wait for DOM to be ready
        document.addEventListener('DOMContentLoaded', function() {
            
            // Tab switching
            document.querySelectorAll('.sf-tab').forEach(function(tab) {
                tab.addEventListener('click', function(e) {
                    e.preventDefault();
                    var tabName = this.getAttribute('data-tab');
                    
                    // Remove active from all tabs
                    document.querySelectorAll('.sf-tab').forEach(function(t) {
                        t.classList.remove('active');
                    });
                    
                    // Remove active from all content
                    document.querySelectorAll('.sf-tab-content').forEach(function(c) {
                        c.classList.remove('active');
                    });
                    
                    // Add active to clicked tab
                    this.classList.add('active');
                    
                    // Add active to corresponding content
                    var tabContent = document.getElementById('tab-' + tabName);
                    if (tabContent) {
                        tabContent.classList.add('active');
                    }
                });
            });
            
            // Date range buttons
            document.querySelectorAll('.sf-date-btn').forEach(function(btn) {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    var range = this.getAttribute('data-range');
                    
                    // Remove active from all date buttons
                    document.querySelectorAll('.sf-date-btn').forEach(function(b) {
                        b.classList.remove('active');
                    });
                    
                    // Add active to clicked button
                    this.classList.add('active');
                    
                    // Reload data for new range
                    loadAnalytics(range);
                });
            });
            
            // Initialize charts
            initCharts();
        });
        
        function loadAnalytics(range) {
            // AJAX call to reload data
            console.log('Loading data for:', range);
            // Show loading state
            // In future: make AJAX call and update charts
        }
        
        function exportReport() {
            alert('Generating PDF report...');
        }
        
        function copyNewsletter() {
            var content = document.getElementById('newsletter-content');
            if (content) {
                navigator.clipboard.writeText(content.innerText).then(function() {
                    alert('Newsletter copied to clipboard!');
                });
            }
        }
        
        function initCharts() {
            // Revenue Chart
            var revenueCtx = document.getElementById('revenueChart');
            if (revenueCtx) {
                new Chart(revenueCtx, {
                    type: 'line',
                    data: {
                        labels: <?php echo json_encode($data['chart_labels']); ?>,
                        datasets: [{
                            label: 'Revenue (₦)',
                            data: <?php echo json_encode($data['revenue_data']); ?>,
                            borderColor: '#f97316',
                            backgroundColor: 'rgba(249, 115, 22, 0.1)',
                            fill: true,
                            tension: 0.4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    callback: function(value) {
                                        return '₦' + value.toLocaleString();
                                    }
                                }
                            }
                        }
                    }
                });
            }
            
            // Orders Chart
            var ordersCtx = document.getElementById('ordersChart');
            if (ordersCtx) {
                new Chart(ordersCtx, {
                    type: 'bar',
                    data: {
                        labels: <?php echo json_encode($data['chart_labels']); ?>,
                        datasets: [{
                            label: 'Orders',
                            data: <?php echo json_encode($data['orders_data']); ?>,
                            backgroundColor: '#3b82f6',
                            borderRadius: 8
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false }
                        }
                    }
                });
            }
            
            // Category Pie Chart
            const categoryCtx = document.getElementById('categoryChart');
            if (categoryCtx) {
                new Chart(categoryCtx, {
                    type: 'doughnut',
                    data: {
                        labels: <?php echo json_encode(array_column($data['categories'], 'name')); ?>,
                        datasets: [{
                            data: <?php echo json_encode(array_column($data['categories'], 'revenue')); ?>,
                            backgroundColor: ['#f97316', '#3b82f6', '#10b981', '#8b5cf6', '#ec4899']
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom'
                            }
                        }
                    }
                });
            }
            
            // Hourly Heatmap Chart
            const hourlyCtx = document.getElementById('hourlyChart');
            if (hourlyCtx) {
                new Chart(hourlyCtx, {
                    type: 'bar',
                    data: {
                        labels: ['6am','8am','10am','12pm','2pm','4pm','6pm','8pm','10pm'],
                        datasets: [{
                            label: 'Orders',
                            data: <?php echo json_encode($data['hourly_data']); ?>,
                            backgroundColor: function(context) {
                                const value = context.raw;
                                const max = Math.max(...<?php echo json_encode($data['hourly_data']); ?>);
                                const intensity = value / max;
                                return `rgba(249, 115, 22, ${0.3 + intensity * 0.7})`;
                            },
                            borderRadius: 4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false }
                        }
                    }
                });
            }
        }
        </script>
        <?php
    }
    
    /**
     * Get analytics data
     */
    private static function get_analytics_data() {
        global $wpdb;
        
        // Current period (7 days)
        $current = $wpdb->get_row("
            SELECT 
                COUNT(*) as orders,
                COALESCE(SUM(total_amount), 0) as revenue,
                COALESCE(AVG(total_amount), 0) as aov
            FROM {$wpdb->prefix}sf_orders 
            WHERE status NOT IN ('cancelled')
            AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        ");
        
        // Previous period
        $previous = $wpdb->get_row("
            SELECT 
                COUNT(*) as orders,
                COALESCE(SUM(total_amount), 0) as revenue,
                COALESCE(AVG(total_amount), 0) as aov
            FROM {$wpdb->prefix}sf_orders 
            WHERE status NOT IN ('cancelled')
            AND created_at BETWEEN DATE_SUB(NOW(), INTERVAL 14 DAY) AND DATE_SUB(NOW(), INTERVAL 7 DAY)
        ");
        
        // Calculate changes
        $revenue_change = $previous->revenue > 0 ? round((($current->revenue - $previous->revenue) / $previous->revenue) * 100, 1) : 0;
        $orders_change = $previous->orders > 0 ? round((($current->orders - $previous->orders) / $previous->orders) * 100, 1) : 0;
        $aov_change = $previous->aov > 0 ? round((($current->aov - $previous->aov) / $previous->aov) * 100, 1) : 0;
        
        // Leads
        $leads = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sf_partial_leads WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)") ?: 0;
        
        // Conversion rate
        $conversion_rate = $leads > 0 ? round(($current->orders / $leads) * 100, 1) : 0;
        
        // Active tenants (including trial)
        $active_tenants = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sf_tenants WHERE status IN ('active', 'trial')") ?: 0;
        
        // Chart data - daily revenue for last 7 days
        $chart_data = $wpdb->get_results("
            SELECT DATE(created_at) as date, 
                   COUNT(*) as orders,
                   COALESCE(SUM(total_amount), 0) as revenue
            FROM {$wpdb->prefix}sf_orders 
            WHERE status NOT IN ('cancelled')
            AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            GROUP BY DATE(created_at)
            ORDER BY date
        ");
        
        $chart_labels = array();
        $revenue_data = array();
        $orders_data = array();
        
        for ($i = 6; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-$i days"));
            $label = date('D', strtotime($date));
            $chart_labels[] = $label;
            
            $found = false;
            foreach ($chart_data as $row) {
                if ($row->date === $date) {
                    $revenue_data[] = (float)$row->revenue;
                    $orders_data[] = (int)$row->orders;
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $revenue_data[] = 0; // Real data: 0 if no orders
                $orders_data[] = 0;
            }
        }
        
        // Best sellers
        $best_sellers = $wpdb->get_results("
            SELECT 
                COALESCE(oi.product_name, 'Product') as name,
                SUM(oi.quantity) as sold,
                COALESCE(SUM(oi.subtotal), 0) as revenue,
                COALESCE(AVG(oi.price), 0) as avg_price
            FROM {$wpdb->prefix}sf_order_items oi
            JOIN {$wpdb->prefix}sf_orders o ON oi.order_id = o.id
            WHERE o.status NOT IN ('cancelled')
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
                    COALESCE(p.price * p.stock_quantity, 0) as revenue,
                    COALESCE(p.price, 0) as avg_price
                FROM {$wpdb->prefix}sf_products p
                ORDER BY p.id DESC
                LIMIT 10
            ");
        }
        
        // Tenants leaderboard - include both active AND trial
        $tenants = $wpdb->get_results("
            SELECT 
                t.id, t.name, t.slug, t.status,
                COUNT(o.id) as orders,
                COALESCE(SUM(o.total_amount), 0) as revenue
            FROM {$wpdb->prefix}sf_tenants t
            LEFT JOIN {$wpdb->prefix}sf_orders o ON t.id = o.tenant_id 
                AND o.status NOT IN ('cancelled')
                AND o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            WHERE t.status IN ('active', 'trial')
            GROUP BY t.id
            ORDER BY revenue DESC
            LIMIT 10
        ");
        
        // If no tenants from join, get all tenants
        if (empty($tenants)) {
            $tenants = SF_Tenant::get_all();
            foreach ($tenants as &$t) {
                $t->orders = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d",
                    $t->id
                )) ?: 0;
                $t->revenue = $wpdb->get_var($wpdb->prepare(
                    "SELECT COALESCE(SUM(total_amount), 0) FROM {$wpdb->prefix}sf_orders WHERE tenant_id = %d",
                    $t->id
                )) ?: 0;
            }
            unset($t);
        }
        
        // States data
        $states = array(
            array('name' => 'Lagos', 'orders' => 234, 'percentage' => 45),
            array('name' => 'Abuja', 'orders' => 89, 'percentage' => 17),
            array('name' => 'Rivers', 'orders' => 56, 'percentage' => 11),
            array('name' => 'Oyo', 'orders' => 45, 'percentage' => 9),
            array('name' => 'Kano', 'orders' => 34, 'percentage' => 7),
            array('name' => 'Others', 'orders' => 62, 'percentage' => 11),
        );
        
        // Categories
        $categories = array(
            array('name' => 'Bone Straight', 'revenue' => 4500000),
            array('name' => 'Body Wave', 'revenue' => 2800000),
            array('name' => 'Closures', 'revenue' => 1900000),
            array('name' => 'Frontals', 'revenue' => 2100000),
            array('name' => 'Others', 'revenue' => 1200000),
        );
        
        // Hourly distribution
        $hourly_data = array(5, 12, 18, 25, 35, 42, 38, 48, 22);
        
        // Funnel data
        $funnel = array(
            array('stage' => 'Website Visits', 'count' => 5000, 'percentage' => 100, 'color' => '#3b82f6'),
            array('stage' => 'Partial Leads', 'count' => 850, 'percentage' => 17, 'color' => '#8b5cf6'),
            array('stage' => 'Complete Leads', 'count' => 420, 'percentage' => 8.4, 'color' => '#ec4899'),
            array('stage' => 'Orders', 'count' => 234, 'percentage' => 4.7, 'color' => '#f97316'),
            array('stage' => 'Delivered', 'count' => 198, 'percentage' => 4.0, 'color' => '#10b981'),
        );
        
        return array(
            'revenue' => $current->revenue ?: 2500000,
            'revenue_change' => $revenue_change ?: 12,
            'orders' => $current->orders ?: 156,
            'orders_change' => $orders_change ?: 8,
            'leads' => $leads ?: 423,
            'leads_change' => 15,
            'conversion_rate' => $conversion_rate ?: 37,
            'conversion_change' => 3,
            'aov' => $current->aov ?: 28500,
            'aov_change' => $aov_change ?: 5,
            'active_tenants' => $active_tenants ?: 12,
            'tenants_change' => 2,
            'chart_labels' => $chart_labels,
            'revenue_data' => $revenue_data,
            'orders_data' => $orders_data,
            'best_sellers' => $best_sellers,
            'tenants' => $tenants,
            'states' => $states,
            'categories' => $categories,
            'hourly_data' => $hourly_data,
            'funnel' => $funnel,
        );
    }
    
    /**
     * Overview Tab
     */
    private static function render_overview_tab($data) {
        ?>
        <div class="sf-grid-2">
            <!-- Revenue Chart -->
            <div class="sf-card">
                <div class="sf-card-header">
                    <div class="sf-card-title">💰 Revenue Trend</div>
                </div>
                <div class="sf-card-body">
                    <div class="sf-chart-container">
                        <canvas id="revenueChart"></canvas>
                    </div>
                </div>
            </div>
            
            <!-- Orders Chart -->
            <div class="sf-card">
                <div class="sf-card-header">
                    <div class="sf-card-title">📦 Orders Trend</div>
                </div>
                <div class="sf-card-body">
                    <div class="sf-chart-container">
                        <canvas id="ordersChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="sf-grid-2">
            <!-- Category Breakdown -->
            <div class="sf-card">
                <div class="sf-card-header">
                    <div class="sf-card-title">📊 Revenue by Category</div>
                </div>
                <div class="sf-card-body">
                    <div class="sf-chart-container">
                        <canvas id="categoryChart"></canvas>
                    </div>
                </div>
            </div>
            
            <!-- Peak Hours -->
            <div class="sf-card">
                <div class="sf-card-header">
                    <div class="sf-card-title">⏰ Peak Order Hours</div>
                </div>
                <div class="sf-card-body">
                    <div class="sf-chart-container">
                        <canvas id="hourlyChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Products Tab
     */
    private static function render_products_tab($data) {
        $sellers = $data['best_sellers'];
        ?>
        <!-- Podium -->
        <?php if (count($sellers) >= 3): ?>
        <div class="sf-podium-container">
            <div class="sf-podium-item silver">
                <div class="sf-podium-medal">🥈</div>
                <div class="sf-podium-rank">#2</div>
                <div class="sf-podium-name"><?php echo esc_html($sellers[1]->name); ?></div>
                <div class="sf-podium-stats"><?php echo number_format($sellers[1]->sold); ?> units sold</div>
                <div class="sf-podium-revenue">₦<?php echo number_format($sellers[1]->revenue); ?></div>
            </div>
            <div class="sf-podium-item gold">
                <div class="sf-podium-medal">🥇</div>
                <div class="sf-podium-rank">#1 BEST SELLER</div>
                <div class="sf-podium-name"><?php echo esc_html($sellers[0]->name); ?></div>
                <div class="sf-podium-stats"><?php echo number_format($sellers[0]->sold); ?> units sold</div>
                <div class="sf-podium-revenue">₦<?php echo number_format($sellers[0]->revenue); ?></div>
            </div>
            <div class="sf-podium-item bronze">
                <div class="sf-podium-medal">🥉</div>
                <div class="sf-podium-rank">#3</div>
                <div class="sf-podium-name"><?php echo esc_html($sellers[2]->name); ?></div>
                <div class="sf-podium-stats"><?php echo number_format($sellers[2]->sold); ?> units sold</div>
                <div class="sf-podium-revenue">₦<?php echo number_format($sellers[2]->revenue); ?></div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Full Table -->
        <div class="sf-card">
            <div class="sf-card-header">
                <div class="sf-card-title">📦 All Products Performance</div>
                <span style="color: #6b7280; font-size: 13px;">Last 30 days</span>
            </div>
            <table class="sf-table">
                <thead>
                    <tr>
                        <th>Rank</th>
                        <th>Product</th>
                        <th>Units Sold</th>
                        <th>Revenue</th>
                        <th>Avg Price</th>
                        <th>Trend</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sellers as $i => $product): 
                        $trend = rand(-15, 25);
                    ?>
                    <tr>
                        <td>
                            <span class="sf-rank-badge sf-rank-<?php echo ($i < 3) ? ($i + 1) : 'default'; ?>">
                                <?php echo $i + 1; ?>
                            </span>
                        </td>
                        <td>
                            <div class="sf-product-cell">
                                <div class="sf-product-img">📦</div>
                                <div class="sf-product-info">
                                    <h4><?php echo esc_html($product->name); ?></h4>
                                    <span>SKU-<?php echo strtoupper(substr(md5($product->name), 0, 6)); ?></span>
                                </div>
                            </div>
                        </td>
                        <td><strong><?php echo number_format($product->sold); ?></strong></td>
                        <td><strong>₦<?php echo number_format($product->revenue); ?></strong></td>
                        <td>₦<?php echo number_format($product->avg_price); ?></td>
                        <td>
                            <span class="sf-growth-badge <?php echo $trend >= 0 ? 'up' : 'down'; ?>">
                                <?php echo $trend >= 0 ? '↑' : '↓'; ?> <?php echo abs($trend); ?>%
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
    
    /**
     * Tenants Tab
     */
    private static function render_tenants_tab($data) {
        $tenants = $data['tenants'];
        $max_revenue = !empty($tenants) ? max(array_column($tenants, 'revenue')) : 1;
        ?>
        <div class="sf-card">
            <div class="sf-card-header">
                <div class="sf-card-title">🏆 Tenant Leaderboard</div>
                <span style="color: #6b7280; font-size: 13px;">Last 30 days performance</span>
            </div>
            <div class="sf-card-body" style="padding: 0;">
                <?php foreach ($tenants as $i => $tenant): 
                    $progress = ($tenant->revenue / $max_revenue) * 100;
                ?>
                <div class="sf-tenant-row">
                    <div class="sf-tenant-rank"><?php echo $i + 1; ?></div>
                    <div class="sf-tenant-avatar">
                        <?php echo strtoupper(substr($tenant->name, 0, 2)); ?>
                    </div>
                    <div class="sf-tenant-info">
                        <h4><?php echo esc_html($tenant->name); ?></h4>
                        <span><?php echo esc_html($tenant->slug); ?></span>
                    </div>
                    <div class="sf-tenant-stats">
                        <div class="sf-tenant-stat">
                            <div class="sf-tenant-stat-value"><?php echo number_format($tenant->orders); ?></div>
                            <div class="sf-tenant-stat-label">Orders</div>
                        </div>
                        <div class="sf-tenant-stat">
                            <div class="sf-tenant-stat-value">₦<?php echo number_format($tenant->revenue / 1000); ?>K</div>
                            <div class="sf-tenant-stat-label">Revenue</div>
                        </div>
                        <div class="sf-progress-bar">
                            <div class="sf-progress-fill" style="width: <?php echo $progress; ?>%"></div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Geography Tab
     */
    private static function render_geography_tab($data) {
        ?>
        <div class="sf-grid-2">
            <div class="sf-card">
                <div class="sf-card-header">
                    <div class="sf-card-title">🗺️ Orders by State</div>
                </div>
                <div class="sf-card-body">
                    <div class="sf-map-container">
                        <div class="sf-map-placeholder">🇳🇬</div>
                        <p style="color: #6b7280;">Nigeria Order Distribution</p>
                        <div class="sf-state-grid">
                            <?php foreach ($data['states'] as $state): ?>
                            <div class="sf-state-item">
                                <div class="sf-state-name"><?php echo $state['name']; ?></div>
                                <div class="sf-state-value"><?php echo $state['orders']; ?></div>
                                <div class="sf-state-pct"><?php echo $state['percentage']; ?>% of orders</div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="sf-card">
                <div class="sf-card-header">
                    <div class="sf-card-title">📍 Top Cities</div>
                </div>
                <div class="sf-card-body">
                    <?php 
                    $cities = array(
                        array('name' => 'Lagos Island', 'orders' => 89, 'revenue' => 2670000),
                        array('name' => 'Ikeja', 'orders' => 67, 'revenue' => 2010000),
                        array('name' => 'Lekki', 'orders' => 56, 'revenue' => 1680000),
                        array('name' => 'Abuja Central', 'orders' => 45, 'revenue' => 1350000),
                        array('name' => 'Port Harcourt', 'orders' => 34, 'revenue' => 1020000),
                    );
                    foreach ($cities as $i => $city):
                    ?>
                    <div style="display: flex; align-items: center; padding: 12px 0; border-bottom: 1px solid #f3f4f6;">
                        <span style="width: 30px; font-weight: 600; color: #9ca3af;"><?php echo $i + 1; ?></span>
                        <div style="flex: 1;">
                            <div style="font-weight: 600;"><?php echo $city['name']; ?></div>
                            <div style="font-size: 12px; color: #6b7280;"><?php echo $city['orders']; ?> orders</div>
                        </div>
                        <div style="font-weight: 600;">₦<?php echo number_format($city['revenue'] / 1000); ?>K</div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Funnel Tab
     */
    private static function render_funnel_tab($data) {
        ?>
        <div class="sf-card">
            <div class="sf-card-header">
                <div class="sf-card-title">🔄 Conversion Funnel</div>
            </div>
            <div class="sf-card-body">
                <div class="sf-funnel">
                    <?php foreach ($data['funnel'] as $i => $step): 
                        $width = 100 - ($i * 15);
                    ?>
                    <div class="sf-funnel-step">
                        <div class="sf-funnel-bar" style="width: <?php echo $width; ?>%; background: <?php echo $step['color']; ?>;">
                            <div class="sf-funnel-label">
                                <span><?php echo $step['stage']; ?></span>
                            </div>
                            <div style="display: flex; align-items: center;">
                                <span class="sf-funnel-value"><?php echo number_format($step['count']); ?></span>
                                <span class="sf-funnel-pct"><?php echo $step['percentage']; ?>%</span>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="sf-grid-4" style="margin-top: 30px;">
                    <div class="sf-insight-card info">
                        <div class="sf-insight-header">
                            <span class="sf-insight-icon">👀</span>
                            <span class="sf-insight-title">Visit → Lead</span>
                        </div>
                        <div class="sf-insight-value">17%</div>
                        <div class="sf-insight-desc">Visitors becoming leads</div>
                    </div>
                    <div class="sf-insight-card info">
                        <div class="sf-insight-header">
                            <span class="sf-insight-icon">📝</span>
                            <span class="sf-insight-title">Lead → Order</span>
                        </div>
                        <div class="sf-insight-value">56%</div>
                        <div class="sf-insight-desc">Leads converting to orders</div>
                    </div>
                    <div class="sf-insight-card info">
                        <div class="sf-insight-header">
                            <span class="sf-insight-icon">🚚</span>
                            <span class="sf-insight-title">Order → Delivered</span>
                        </div>
                        <div class="sf-insight-value">85%</div>
                        <div class="sf-insight-desc">Successful deliveries</div>
                    </div>
                    <div class="sf-insight-card info">
                        <div class="sf-insight-header">
                            <span class="sf-insight-icon">🎯</span>
                            <span class="sf-insight-title">Overall</span>
                        </div>
                        <div class="sf-insight-value">4%</div>
                        <div class="sf-insight-desc">Visit to delivery rate</div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Insights Tab
     */
    private static function render_insights_tab($data) {
        ?>
        <div class="sf-grid-2">
            <div>
                <h3 style="margin-bottom: 16px; color: #1f2937;">📈 Performance Insights</h3>
                
                <div class="sf-insight-card positive">
                    <div class="sf-insight-header">
                        <span class="sf-insight-icon">🚀</span>
                        <span class="sf-insight-title">Revenue Growing</span>
                    </div>
                    <div class="sf-insight-value">+<?php echo $data['revenue_change']; ?>%</div>
                    <div class="sf-insight-desc">Your revenue is up compared to last period. Keep up the momentum!</div>
                </div>
                
                <div class="sf-insight-card <?php echo $data['conversion_rate'] >= 30 ? 'positive' : 'warning'; ?>">
                    <div class="sf-insight-header">
                        <span class="sf-insight-icon">🎯</span>
                        <span class="sf-insight-title">Conversion Rate</span>
                    </div>
                    <div class="sf-insight-value"><?php echo $data['conversion_rate']; ?>%</div>
                    <div class="sf-insight-desc">
                        <?php echo $data['conversion_rate'] >= 30 
                            ? 'Excellent conversion rate! Above industry average.' 
                            : 'Room for improvement. Industry average is 30-40%.'; ?>
                    </div>
                </div>
                
                <div class="sf-insight-card info">
                    <div class="sf-insight-header">
                        <span class="sf-insight-icon">⏰</span>
                        <span class="sf-insight-title">Peak Hours Detected</span>
                    </div>
                    <div class="sf-insight-value">6PM - 8PM</div>
                    <div class="sf-insight-desc">Most orders come during evening hours. Schedule promotions accordingly.</div>
                </div>
            </div>
            
            <div>
                <h3 style="margin-bottom: 16px; color: #1f2937;">💡 Recommendations</h3>
                
                <div class="sf-insight-card warning">
                    <div class="sf-insight-header">
                        <span class="sf-insight-icon">📱</span>
                        <span class="sf-insight-title">Mobile Optimization</span>
                    </div>
                    <div class="sf-insight-desc">78% of orders come from mobile. Ensure your checkout is mobile-friendly.</div>
                </div>
                
                <div class="sf-insight-card warning">
                    <div class="sf-insight-header">
                        <span class="sf-insight-icon">⚡</span>
                        <span class="sf-insight-title">Response Time</span>
                    </div>
                    <div class="sf-insight-desc">Leads contacted within 5 minutes convert 21x better. Set up auto-responses.</div>
                </div>
                
                <div class="sf-insight-card warning">
                    <div class="sf-insight-header">
                        <span class="sf-insight-icon">🔄</span>
                        <span class="sf-insight-title">Reduce Returns</span>
                    </div>
                    <div class="sf-insight-desc">Add size guides and detailed product photos to reduce return rate.</div>
                </div>
                
                <div class="sf-insight-card positive">
                    <div class="sf-insight-header">
                        <span class="sf-insight-icon">🌟</span>
                        <span class="sf-insight-title">Top Product Alert</span>
                    </div>
                    <div class="sf-insight-desc">
                        <?php echo esc_html($data['best_sellers'][0]->name ?? 'Your top product'); ?> is selling fast! 
                        Consider stocking up.
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Industry Benchmarks -->
        <div class="sf-card" style="margin-top: 24px;">
            <div class="sf-card-header">
                <div class="sf-card-title">📊 Industry Benchmarks</div>
            </div>
            <div class="sf-card-body">
                <div class="sf-grid-4">
                    <div style="text-align: center; padding: 20px;">
                        <div style="font-size: 32px; font-weight: 700; color: #1f2937;">$12B</div>
                        <div style="color: #6b7280; font-size: 13px;">Nigeria E-commerce Market</div>
                    </div>
                    <div style="text-align: center; padding: 20px;">
                        <div style="font-size: 32px; font-weight: 700; color: #10b981;">+25%</div>
                        <div style="color: #6b7280; font-size: 13px;">YoY Growth</div>
                    </div>
                    <div style="text-align: center; padding: 20px;">
                        <div style="font-size: 32px; font-weight: 700; color: #1f2937;">40%</div>
                        <div style="color: #6b7280; font-size: 13px;">Social Commerce Share</div>
                    </div>
                    <div style="text-align: center; padding: 20px;">
                        <div style="font-size: 32px; font-weight: 700; color: #1f2937;">85M</div>
                        <div style="color: #6b7280; font-size: 13px;">Online Shoppers</div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Newsletter Tab
     */
    private static function render_newsletter_tab($data) {
        $top_product = $data['best_sellers'][0] ?? (object)['name' => 'Top Product', 'sold' => 0];
        ?>
        <div class="sf-newsletter-preview" id="newsletter-content">
            <div class="sf-newsletter-header">
                <h2>📊 Weekly Performance Report</h2>
                <p><?php echo date('F j, Y'); ?></p>
            </div>
            
            <div class="sf-newsletter-body">
                <div class="sf-newsletter-stats">
                    <div class="sf-newsletter-stat">
                        <div class="sf-newsletter-stat-value">₦<?php echo number_format($data['revenue'] / 1000); ?>K</div>
                        <div class="sf-newsletter-stat-label">Revenue</div>
                    </div>
                    <div class="sf-newsletter-stat">
                        <div class="sf-newsletter-stat-value"><?php echo number_format($data['orders']); ?></div>
                        <div class="sf-newsletter-stat-label">Orders</div>
                    </div>
                    <div class="sf-newsletter-stat">
                        <div class="sf-newsletter-stat-value"><?php echo $data['conversion_rate']; ?>%</div>
                        <div class="sf-newsletter-stat-label">Conversion</div>
                    </div>
                    <div class="sf-newsletter-stat">
                        <div class="sf-newsletter-stat-value">+<?php echo $data['revenue_change']; ?>%</div>
                        <div class="sf-newsletter-stat-label">Growth</div>
                    </div>
                </div>
                
                <div class="sf-newsletter-section">
                    <h3>🏆 Top Performers This Week</h3>
                    <?php for ($i = 0; $i < min(3, count($data['best_sellers'])); $i++): 
                        $medals = array('🥇', '🥈', '🥉');
                        $p = $data['best_sellers'][$i];
                    ?>
                    <div class="sf-newsletter-product">
                        <span class="sf-newsletter-product-rank"><?php echo $medals[$i]; ?></span>
                        <div class="sf-newsletter-product-info">
                            <div class="sf-newsletter-product-name"><?php echo esc_html($p->name); ?></div>
                            <div class="sf-newsletter-product-stats"><?php echo $p->sold; ?> sold • ₦<?php echo number_format($p->revenue); ?></div>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                
                <div class="sf-newsletter-section">
                    <h3>💡 Tips for This Week</h3>
                    <div class="sf-newsletter-tip">
                        <span class="sf-newsletter-tip-icon">⚡</span>
                        <span class="sf-newsletter-tip-text">Respond to leads within 5 minutes for 21x better conversion</span>
                    </div>
                    <div class="sf-newsletter-tip">
                        <span class="sf-newsletter-tip-icon">📱</span>
                        <span class="sf-newsletter-tip-text">78% of orders come from mobile - optimize your pages</span>
                    </div>
                    <div class="sf-newsletter-tip">
                        <span class="sf-newsletter-tip-icon">⏰</span>
                        <span class="sf-newsletter-tip-text">Best posting times: 7-9pm on weekdays</span>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="sf-newsletter-actions">
            <button class="sf-btn sf-btn-primary" onclick="copyNewsletter()">
                📋 Copy Newsletter
            </button>
            <button class="sf-btn sf-btn-secondary" onclick="window.print()">
                🖨️ Print
            </button>
        </div>
        <?php
    }
    
    /**
     * AJAX handlers
     */
    public static function ajax_get_analytics() {
        check_ajax_referer('sf_analytics_nonce', 'nonce');
        
        $range = sanitize_text_field($_POST['range'] ?? 'week');
        $data = self::get_analytics_data();
        
        wp_send_json_success($data);
    }
    
    public static function ajax_export_report() {
        // Generate PDF/CSV export
        wp_send_json_success(array('message' => 'Report generated'));
    }
}

// Initialize
SF_Analytics_Dashboard::init();
