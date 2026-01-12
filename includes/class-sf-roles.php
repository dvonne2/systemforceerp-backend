<?php
/**
 * SystemForce ERP Roles & Capabilities
 */

if (!defined('ABSPATH')) exit;

class SF_Roles {
    
    public static function init() {
        self::create_roles();
    }
    
    public static function create_roles() {
        // Delivery Agent
        add_role('sf_delivery_agent', 'Delivery Agent', array(
            'read' => true,
            'sf_view_own_deliveries' => true,
            'sf_update_delivery_status' => true,
            'sf_view_own_earnings' => true,
        ));
        
        // Telesales
        add_role('sf_telesales', 'Telesales Agent', array(
            'read' => true,
            'sf_view_orders' => true,
            'sf_create_orders' => true,
            'sf_update_orders' => true,
            'sf_view_customers' => true,
            'sf_create_customers' => true,
            'sf_log_calls' => true,
        ));
        
        // Inventory Officer
        add_role('sf_inventory_officer', 'Inventory Officer', array(
            'read' => true,
            'sf_view_inventory' => true,
            'sf_manage_inventory' => true,
            'sf_view_stock_movements' => true,
        ));
        
        // Auditor
        add_role('sf_auditor', 'Auditor', array(
            'read' => true,
            'sf_view_audits' => true,
            'sf_create_audits' => true,
            'sf_view_discrepancies' => true,
            'sf_manage_discrepancies' => true,
        ));
        
        // Logistics Officer
        add_role('sf_logistics_officer', 'Logistics Officer', array(
            'read' => true,
            'sf_view_orders' => true,
            'sf_assign_deliveries' => true,
            'sf_view_delivery_agents' => true,
            'sf_manage_routes' => true,
        ));
        
        // Accountant
        add_role('sf_accountant', 'Accountant', array(
            'read' => true,
            'sf_view_payments' => true,
            'sf_process_payments' => true,
            'sf_view_remittances' => true,
            'sf_manage_remittances' => true,
            'sf_view_recoveries' => true,
        ));
        
        // Media Buyer
        add_role('sf_media_buyer', 'Media Buyer', array(
            'read' => true,
            'sf_view_marketing' => true,
            'sf_manage_campaigns' => true,
            'sf_view_analytics' => true,
        ));
        
        // HR Manager
        add_role('sf_hr_manager', 'HR Manager', array(
            'read' => true,
            'sf_view_employees' => true,
            'sf_manage_employees' => true,
            'sf_view_attendance' => true,
            'sf_manage_leave' => true,
            'sf_view_payroll' => true,
            'sf_manage_payroll' => true,
        ));
        
        // General Manager
        add_role('sf_general_manager', 'General Manager', array(
            'read' => true,
            'sf_view_orders' => true,
            'sf_view_inventory' => true,
            'sf_view_delivery_agents' => true,
            'sf_view_audits' => true,
            'sf_view_payments' => true,
            'sf_view_employees' => true,
            'sf_view_analytics' => true,
            'sf_manage_escalations' => true,
            'sf_approve_requests' => true,
        ));
        
        // CEO
        add_role('sf_ceo', 'CEO', array(
            'read' => true,
            'sf_view_all' => true,
            'sf_approve_all' => true,
            'sf_view_analytics' => true,
            'sf_view_financials' => true,
            'sf_manage_settings' => true,
        ));
        
        // Admin (Tenant Admin)
        add_role('sf_admin', 'SystemForce Admin', array(
            'read' => true,
            'sf_view_all' => true,
            'sf_manage_all' => true,
            'sf_manage_users' => true,
            'sf_manage_settings' => true,
        ));
        
        // Add capabilities to administrator
        $admin = get_role('administrator');
        if ($admin) {
            $admin->add_cap('sf_view_all');
            $admin->add_cap('sf_manage_all');
            $admin->add_cap('sf_manage_users');
            $admin->add_cap('sf_manage_settings');
            $admin->add_cap('sf_super_admin');
        }
    }
    
    public static function get_role_display_name($role) {
        $names = array(
            'sf_delivery_agent' => 'Delivery Agent',
            'sf_telesales' => 'Telesales',
            'sf_inventory_officer' => 'Inventory Officer',
            'sf_auditor' => 'Auditor',
            'sf_logistics_officer' => 'Logistics Officer',
            'sf_accountant' => 'Accountant',
            'sf_media_buyer' => 'Media Buyer',
            'sf_hr_manager' => 'HR Manager',
            'sf_general_manager' => 'General Manager',
            'sf_ceo' => 'CEO',
            'sf_admin' => 'Admin',
            'administrator' => 'Super Admin',
        );
        
        return isset($names[$role]) ? $names[$role] : ucfirst(str_replace('_', ' ', $role));
    }
    
    public static function get_all_sf_roles() {
        return array(
            'sf_delivery_agent',
            'sf_telesales',
            'sf_inventory_officer',
            'sf_auditor',
            'sf_logistics_officer',
            'sf_accountant',
            'sf_media_buyer',
            'sf_hr_manager',
            'sf_general_manager',
            'sf_ceo',
            'sf_admin',
        );
    }
}
