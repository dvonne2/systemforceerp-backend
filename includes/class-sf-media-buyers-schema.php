<?php
/**
 * SystemForce ERP - Media Buyers Module Schema
 * Database tables for media buyer management, compensation, and tracking
 * 
 * Based on Vitalvida Media Buyer Offer Letter
 * 
 * @package SystemForce_ERP
 * @subpackage Media_Buyers
 * @version 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class SF_Media_Buyers_Schema {

    /**
     * Create all media buyers tables
     */
    public static function create_tables() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

        // =====================================================================
        // TABLE 1: sf_media_buyers - Core media buyer profiles
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_media_buyers';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Personal Info
            full_name VARCHAR(255) NOT NULL,
            email VARCHAR(255) NOT NULL,
            phone VARCHAR(50) DEFAULT NULL,
            
            -- Employment Details
            employee_id VARCHAR(50) DEFAULT NULL,
            status ENUM('PENDING', 'ACTIVE', 'PROBATION', 'SUSPENDED', 'TERMINATED') DEFAULT 'PENDING',
            start_date DATE NOT NULL,
            end_date DATE DEFAULT NULL,
            termination_reason TEXT DEFAULT NULL,
            
            -- Tracking Attribution
            utm_code VARCHAR(50) NOT NULL,
            landing_page_slug VARCHAR(100) DEFAULT NULL,
            tracking_method ENUM('UTM', 'LANDING_PAGE', 'BOTH') DEFAULT 'UTM',
            
            -- Ad Account Access
            ad_account_access TINYINT(1) DEFAULT 1,
            daily_ad_budget DECIMAL(14,2) DEFAULT 16000.00,
            current_ad_budget DECIMAL(14,2) DEFAULT 16000.00,
            
            -- Compensation Settings (can override defaults)
            base_salary_monthly DECIMAL(14,2) DEFAULT 520000.00,
            min_orders_daily INT DEFAULT 100,
            target_orders_daily INT DEFAULT 300,
            max_cpc DECIMAL(10,2) DEFAULT 5000.00,
            bonus_per_extra_order DECIMAL(10,2) DEFAULT 200.00,
            
            -- Annual Bonuses Earned
            joining_bonus_earned TINYINT(1) DEFAULT 0,
            joining_bonus_paid_at DATETIME DEFAULT NULL,
            training_bonus_earned TINYINT(1) DEFAULT 0,
            training_bonus_paid_at DATETIME DEFAULT NULL,
            loyalty_bonus_earned TINYINT(1) DEFAULT 0,
            loyalty_bonus_paid_at DATETIME DEFAULT NULL,
            
            -- Meta Info
            meta_certification TINYINT(1) DEFAULT 0,
            meta_certification_date DATE DEFAULT NULL,
            case_studies_count INT DEFAULT 0,
            meeting_attendance_rate DECIMAL(5,2) DEFAULT 100.00,
            
            -- Bank Details
            bank_name VARCHAR(100) DEFAULT NULL,
            bank_account_number VARCHAR(50) DEFAULT NULL,
            bank_account_name VARCHAR(255) DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_utm_code (tenant_id, utm_code),
            UNIQUE KEY idx_email (tenant_id, email),
            KEY idx_tenant_status (tenant_id, status),
            KEY idx_user (user_id)
        ) $charset_collate;";
        dbDelta($sql);

        // =====================================================================
        // TABLE 2: sf_media_buyer_daily_stats - Daily performance tracking
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_media_buyer_daily_stats';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            media_buyer_id BIGINT UNSIGNED NOT NULL,
            stat_date DATE NOT NULL,
            
            -- Order Metrics
            orders_count INT DEFAULT 0,
            orders_delivered INT DEFAULT 0,
            orders_cancelled INT DEFAULT 0,
            orders_returned INT DEFAULT 0,
            
            -- Revenue Metrics
            gross_revenue DECIMAL(14,2) DEFAULT 0.00,
            net_revenue DECIMAL(14,2) DEFAULT 0.00,
            
            -- Ad Spend Metrics
            ad_spend DECIMAL(14,2) DEFAULT 0.00,
            impressions BIGINT DEFAULT 0,
            clicks INT DEFAULT 0,
            ctr DECIMAL(5,4) DEFAULT 0.0000,
            cpc DECIMAL(10,2) DEFAULT 0.00,
            cost_per_conversion DECIMAL(10,2) DEFAULT 0.00,
            
            -- Calculated ROAS
            roas DECIMAL(10,4) DEFAULT 0.0000,
            
            -- Daily Earnings Calculation
            base_salary_earned DECIMAL(14,2) DEFAULT 0.00,
            performance_bonus DECIMAL(14,2) DEFAULT 0.00,
            allowances_earned DECIMAL(14,2) DEFAULT 0.00,
            cpc_penalty DECIMAL(14,2) DEFAULT 0.00,
            total_earned DECIMAL(14,2) DEFAULT 0.00,
            
            -- Flags
            target_hit TINYINT(1) DEFAULT 0,
            min_orders_met TINYINT(1) DEFAULT 0,
            cpc_exceeded TINYINT(1) DEFAULT 0,
            
            -- Daily Report
            daily_report_submitted TINYINT(1) DEFAULT 0,
            daily_report_submitted_at DATETIME DEFAULT NULL,
            daily_report_notes TEXT DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_buyer_date (tenant_id, media_buyer_id, stat_date),
            KEY idx_date (tenant_id, stat_date),
            KEY idx_buyer (media_buyer_id)
        ) $charset_collate;";
        dbDelta($sql);

        // =====================================================================
        // TABLE 3: sf_media_buyer_orders - Order attribution tracking
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_media_buyer_orders';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            media_buyer_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            
            -- Attribution Data
            utm_source VARCHAR(100) DEFAULT NULL,
            utm_medium VARCHAR(100) DEFAULT NULL,
            utm_campaign VARCHAR(255) DEFAULT NULL,
            utm_content VARCHAR(255) DEFAULT NULL,
            utm_term VARCHAR(255) DEFAULT NULL,
            
            -- Landing Page
            landing_page VARCHAR(255) DEFAULT NULL,
            referrer_url TEXT DEFAULT NULL,
            
            -- Order Details (denormalized for reporting)
            order_date DATE NOT NULL,
            order_amount DECIMAL(14,2) DEFAULT 0.00,
            order_status VARCHAR(50) DEFAULT NULL,
            
            -- Attribution Confidence
            attribution_method ENUM('UTM', 'LANDING_PAGE', 'MANUAL') DEFAULT 'UTM',
            attribution_confidence DECIMAL(5,2) DEFAULT 100.00,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_order (tenant_id, order_id),
            KEY idx_buyer_date (media_buyer_id, order_date),
            KEY idx_date (tenant_id, order_date),
            KEY idx_campaign (utm_campaign)
        ) $charset_collate;";
        dbDelta($sql);

        // =====================================================================
        // TABLE 4: sf_media_buyer_ad_spend - Daily ad spend tracking
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_media_buyer_ad_spend';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            media_buyer_id BIGINT UNSIGNED NOT NULL,
            spend_date DATE NOT NULL,
            
            -- Platform
            platform ENUM('META', 'GOOGLE', 'TIKTOK', 'OTHER') DEFAULT 'META',
            campaign_id VARCHAR(100) DEFAULT NULL,
            campaign_name VARCHAR(255) DEFAULT NULL,
            
            -- Spend Metrics
            amount_spent DECIMAL(14,2) DEFAULT 0.00,
            currency VARCHAR(10) DEFAULT 'NGN',
            
            -- Performance Metrics
            impressions BIGINT DEFAULT 0,
            reach BIGINT DEFAULT 0,
            clicks INT DEFAULT 0,
            conversions INT DEFAULT 0,
            
            -- Calculated Metrics
            cpm DECIMAL(10,2) DEFAULT 0.00,
            cpc DECIMAL(10,2) DEFAULT 0.00,
            cost_per_conversion DECIMAL(10,2) DEFAULT 0.00,
            ctr DECIMAL(5,4) DEFAULT 0.0000,
            
            -- Source
            source ENUM('API', 'MANUAL', 'CSV_IMPORT') DEFAULT 'MANUAL',
            external_id VARCHAR(100) DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_buyer_date_campaign (tenant_id, media_buyer_id, spend_date, campaign_id),
            KEY idx_date (tenant_id, spend_date),
            KEY idx_buyer (media_buyer_id)
        ) $charset_collate;";
        dbDelta($sql);

        // =====================================================================
        // TABLE 5: sf_media_buyer_payroll - Bi-weekly payroll records
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_media_buyer_payroll';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            media_buyer_id BIGINT UNSIGNED NOT NULL,
            
            -- Pay Period
            period_start DATE NOT NULL,
            period_end DATE NOT NULL,
            period_type ENUM('FIRST_HALF', 'SECOND_HALF') NOT NULL,
            pay_month INT NOT NULL,
            pay_year INT NOT NULL,
            
            -- Work Stats
            work_days INT DEFAULT 0,
            total_orders INT DEFAULT 0,
            avg_daily_orders DECIMAL(10,2) DEFAULT 0.00,
            
            -- Ad Spend Stats
            total_ad_spend DECIMAL(14,2) DEFAULT 0.00,
            avg_cpc DECIMAL(10,2) DEFAULT 0.00,
            cpc_within_limit TINYINT(1) DEFAULT 1,
            
            -- Earnings Breakdown
            base_salary DECIMAL(14,2) DEFAULT 0.00,
            base_salary_prorated DECIMAL(14,2) DEFAULT 0.00,
            performance_bonus DECIMAL(14,2) DEFAULT 0.00,
            allowances DECIMAL(14,2) DEFAULT 0.00,
            
            -- Deductions
            cpc_penalty DECIMAL(14,2) DEFAULT 0.00,
            other_deductions DECIMAL(14,2) DEFAULT 0.00,
            deduction_notes TEXT DEFAULT NULL,
            
            -- Bonuses
            special_bonus DECIMAL(14,2) DEFAULT 0.00,
            bonus_notes TEXT DEFAULT NULL,
            
            -- Totals
            gross_pay DECIMAL(14,2) DEFAULT 0.00,
            total_deductions DECIMAL(14,2) DEFAULT 0.00,
            net_pay DECIMAL(14,2) DEFAULT 0.00,
            
            -- Payment Status
            status ENUM('DRAFT', 'PENDING_APPROVAL', 'APPROVED', 'PAID', 'DISPUTED', 'CANCELLED') DEFAULT 'DRAFT',
            approved_by BIGINT UNSIGNED DEFAULT NULL,
            approved_at DATETIME DEFAULT NULL,
            paid_at DATETIME DEFAULT NULL,
            payment_reference VARCHAR(100) DEFAULT NULL,
            
            -- Revenue Generated (for company tracking)
            revenue_generated DECIMAL(14,2) DEFAULT 0.00,
            profit_contribution DECIMAL(14,2) DEFAULT 0.00,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_buyer_period (tenant_id, media_buyer_id, pay_year, pay_month, period_type),
            KEY idx_period (tenant_id, pay_year, pay_month),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);

        // =====================================================================
        // TABLE 6: sf_media_buyer_bonuses - Annual/special bonus tracking
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_media_buyer_bonuses';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            media_buyer_id BIGINT UNSIGNED NOT NULL,
            
            -- Bonus Type
            bonus_type ENUM(
                'JOINING',
                'TRAINING',
                '13TH_MONTH',
                'LOYALTY',
                'REFERRAL',
                'PERFORMANCE',
                'SPECIAL'
            ) NOT NULL,
            
            -- Details
            amount DECIMAL(14,2) NOT NULL,
            description TEXT DEFAULT NULL,
            
            -- Conditions Met
            conditions_met TEXT DEFAULT NULL,
            
            -- Referral Specific
            referred_buyer_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Status
            status ENUM('PENDING', 'APPROVED', 'PAID', 'CANCELLED') DEFAULT 'PENDING',
            earned_date DATE NOT NULL,
            paid_date DATE DEFAULT NULL,
            payroll_id BIGINT UNSIGNED DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            approved_by BIGINT UNSIGNED DEFAULT NULL,
            
            PRIMARY KEY (id),
            KEY idx_buyer (media_buyer_id),
            KEY idx_type (tenant_id, bonus_type),
            KEY idx_status (tenant_id, status)
        ) $charset_collate;";
        dbDelta($sql);

        // =====================================================================
        // TABLE 7: sf_media_buyer_daily_reports - Daily report submissions
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_media_buyer_daily_reports';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            media_buyer_id BIGINT UNSIGNED NOT NULL,
            report_date DATE NOT NULL,
            
            -- Report Content
            orders_today INT DEFAULT 0,
            ad_spend_today DECIMAL(14,2) DEFAULT 0.00,
            top_performing_ad TEXT DEFAULT NULL,
            challenges TEXT DEFAULT NULL,
            plans_tomorrow TEXT DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            
            -- Submission
            submitted_at DATETIME NOT NULL,
            submitted_on_time TINYINT(1) DEFAULT 1,
            
            -- Review
            reviewed_by BIGINT UNSIGNED DEFAULT NULL,
            reviewed_at DATETIME DEFAULT NULL,
            feedback TEXT DEFAULT NULL,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_buyer_date (tenant_id, media_buyer_id, report_date),
            KEY idx_date (tenant_id, report_date)
        ) $charset_collate;";
        dbDelta($sql);

        // =====================================================================
        // TABLE 8: sf_media_buyer_meetings - Weekly meeting attendance
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_media_buyer_meetings';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            
            -- Meeting Details
            meeting_date DATETIME NOT NULL,
            meeting_type ENUM('WEEKLY_STRATEGY', 'TRAINING', 'PERFORMANCE_REVIEW', 'OTHER') DEFAULT 'WEEKLY_STRATEGY',
            title VARCHAR(255) DEFAULT NULL,
            description TEXT DEFAULT NULL,
            duration_minutes INT DEFAULT 60,
            
            -- Attendance (stored as JSON or separate table)
            attendees_expected TEXT DEFAULT NULL,
            
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            
            PRIMARY KEY (id),
            KEY idx_tenant_date (tenant_id, meeting_date)
        ) $charset_collate;";
        dbDelta($sql);

        // =====================================================================
        // TABLE 9: sf_media_buyer_meeting_attendance - Attendance records
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_media_buyer_meeting_attendance';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            meeting_id BIGINT UNSIGNED NOT NULL,
            media_buyer_id BIGINT UNSIGNED NOT NULL,
            
            -- Attendance
            status ENUM('PRESENT', 'ABSENT', 'EXCUSED', 'LATE') DEFAULT 'ABSENT',
            joined_at DATETIME DEFAULT NULL,
            left_at DATETIME DEFAULT NULL,
            
            -- Participation
            participation_score INT DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_meeting_buyer (meeting_id, media_buyer_id),
            KEY idx_buyer (media_buyer_id)
        ) $charset_collate;";
        dbDelta($sql);

        // =====================================================================
        // TABLE 10: sf_media_buyer_clawbacks - Refund clawback tracking
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_media_buyer_clawbacks';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            media_buyer_id BIGINT UNSIGNED NOT NULL,
            
            -- Original Order & Attribution
            order_id BIGINT UNSIGNED NOT NULL,
            attribution_id BIGINT UNSIGNED NOT NULL,
            original_order_date DATE NOT NULL,
            original_order_amount DECIMAL(14,2) NOT NULL,
            
            -- Original Commission Paid
            original_commission_paid DECIMAL(14,2) NOT NULL,
            original_payroll_id BIGINT UNSIGNED DEFAULT NULL,
            original_paid_date DATE DEFAULT NULL,
            
            -- Refund Details
            refund_date DATE NOT NULL,
            refund_amount DECIMAL(14,2) NOT NULL,
            refund_reason ENUM('CUSTOMER_RETURN', 'CUSTOMER_CANCEL', 'FRAUD', 'NON_DELIVERY', 'OTHER') DEFAULT 'CUSTOMER_RETURN',
            
            -- Clawback Calculation
            clawback_amount DECIMAL(14,2) NOT NULL,
            clawback_status ENUM('PENDING', 'APPLIED', 'PARTIAL', 'WAIVED') DEFAULT 'PENDING',
            clawback_payroll_id BIGINT UNSIGNED DEFAULT NULL,
            clawback_applied_date DATE DEFAULT NULL,
            
            -- Audit
            notes TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_order (tenant_id, order_id),
            KEY idx_buyer_status (media_buyer_id, clawback_status),
            KEY idx_refund_date (tenant_id, refund_date)
        ) $charset_collate;";
        dbDelta($sql);

        // =====================================================================
        // TABLE 11: sf_media_buyer_order_lifecycle - Order status history for carryover
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_media_buyer_order_lifecycle';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            media_buyer_id BIGINT UNSIGNED NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            attribution_id BIGINT UNSIGNED NOT NULL,
            
            -- Source Period (when order was created)
            source_month INT NOT NULL,
            source_year INT NOT NULL,
            
            -- Close Period (when order was delivered/paid)
            close_month INT DEFAULT NULL,
            close_year INT DEFAULT NULL,
            
            -- Status Tracking
            current_status ENUM('CREATED', 'PAID', 'DELIVERED', 'REFUNDED', 'CANCELLED') DEFAULT 'CREATED',
            is_closed TINYINT(1) DEFAULT 0,
            is_carryover TINYINT(1) DEFAULT 0,
            
            -- Commission Tracking
            commission_eligible TINYINT(1) DEFAULT 0,
            commission_amount DECIMAL(14,2) DEFAULT 0.00,
            commission_paid TINYINT(1) DEFAULT 0,
            commission_payroll_id BIGINT UNSIGNED DEFAULT NULL,
            
            -- Timestamps
            created_at DATETIME NOT NULL,
            paid_at DATETIME DEFAULT NULL,
            delivered_at DATETIME DEFAULT NULL,
            refunded_at DATETIME DEFAULT NULL,
            closed_at DATETIME DEFAULT NULL,
            
            PRIMARY KEY (id),
            UNIQUE KEY idx_order (tenant_id, order_id),
            KEY idx_buyer_source (media_buyer_id, source_year, source_month),
            KEY idx_buyer_close (media_buyer_id, close_year, close_month),
            KEY idx_status (tenant_id, current_status, is_closed)
        ) $charset_collate;";
        dbDelta($sql);

        // =====================================================================
        // TABLE 12: sf_media_buyer_budget_history - Budget change log
        // =====================================================================
        $table_name = $wpdb->prefix . 'sf_media_buyer_budget_history';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id BIGINT UNSIGNED NOT NULL,
            media_buyer_id BIGINT UNSIGNED NOT NULL,
            
            -- Budget Change
            previous_budget DECIMAL(14,2) NOT NULL,
            new_budget DECIMAL(14,2) NOT NULL,
            change_reason TEXT DEFAULT NULL,
            
            -- Trigger
            triggered_by ENUM('PERFORMANCE', 'MANUAL', 'POLICY', 'PROBATION') DEFAULT 'MANUAL',
            performance_basis TEXT DEFAULT NULL,
            
            effective_date DATE NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            
            PRIMARY KEY (id),
            KEY idx_buyer (media_buyer_id),
            KEY idx_date (tenant_id, effective_date)
        ) $charset_collate;";
        dbDelta($sql);

        return true;
    }

    /**
     * Drop all media buyers tables
     */
    public static function drop_tables() {
        global $wpdb;
        
        $tables = [
            'sf_media_buyer_budget_history',
            'sf_media_buyer_meeting_attendance',
            'sf_media_buyer_meetings',
            'sf_media_buyer_daily_reports',
            'sf_media_buyer_bonuses',
            'sf_media_buyer_payroll',
            'sf_media_buyer_ad_spend',
            'sf_media_buyer_orders',
            'sf_media_buyer_daily_stats',
            'sf_media_buyers'
        ];
        
        foreach ($tables as $table) {
            $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}{$table}");
        }
        
        return true;
    }
}
