<?php
/**
 * SystemForce ERP - Cash Ledger Engine
 * 
 * The single source of truth for all money movements.
 * Implements proper double-entry accounting:
 * - Every transaction has balanced debits and credits
 * - Assets = Liabilities + Equity
 * - Complete audit trail
 */

if (!defined('ABSPATH')) exit;

class SF_Ledger {
    
    /**
     * Get tenant ID from context
     */
    private static function tenant_id() {
        return SF_API::get_tenant_id();
    }
    
    /**
     * Generate unique reference
     */
    private static function generate_ref($prefix = 'JE') {
        return $prefix . '-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid(random_int(), true)), 0, 6));
    }
    
    // =========================================================================
    // CHART OF ACCOUNTS
    // =========================================================================
    
    /**
     * Get full chart of accounts
     */
    public static function get_chart_of_accounts($tenant_id = null, $include_inactive = false) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $where = "WHERE tenant_id = %d";
        $params = [$t];
        
        if (!$include_inactive) {
            $where .= " AND is_active = 1";
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_ledger_accounts 
             $where ORDER BY account_code ASC",
            $params
        ));
    }
    
    /**
     * Get account by ID or code
     */
    public static function get_account($identifier, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        if (is_numeric($identifier)) {
            return $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_ledger_accounts WHERE id = %d AND tenant_id = %d",
                $identifier, $t
            ));
        } else {
            return $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sf_ledger_accounts WHERE account_code = %s AND tenant_id = %d",
                $identifier, $t
            ));
        }
    }
    
    /**
     * Get accounts by type
     */
    public static function get_accounts_by_type($type, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_ledger_accounts 
             WHERE tenant_id = %d AND account_type = %s AND is_active = 1
             ORDER BY account_code ASC",
            $t, $type
        ));
    }
    
    /**
     * Create custom account
     */
    public static function create_account($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Validate unique code
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}sf_ledger_accounts WHERE tenant_id = %d AND account_code = %s",
            $t, $data['account_code']
        ));
        
        if ($exists) {
            return new WP_Error('duplicate_code', __('Account code already exists', 'systemforce-erp'));
        }
        
        // Determine normal balance based on type
        $normal_balance = in_array($data['account_type'], ['asset', 'expense']) ? 'debit' : 'credit';
        
        $wpdb->insert($wpdb->prefix . 'sf_ledger_accounts', [
            'tenant_id' => $t,
            'account_code' => sanitize_text_field($data['account_code']),
            'account_name' => sanitize_text_field($data['account_name']),
            'account_type' => $data['account_type'],
            'account_subtype' => sanitize_text_field($data['account_subtype'] ?? ''),
            'parent_id' => intval($data['parent_id'] ?? 0) ?: null,
            'description' => sanitize_textarea_field($data['description'] ?? ''),
            'normal_balance' => $normal_balance,
            'is_system' => 0,
            'is_active' => 1,
            'display_order' => intval($data['account_code']),
            'created_at' => current_time('mysql'),
        ]);
        
        $account_id = $wpdb->insert_id;
        
        self::audit('account_created', 'account', $account_id, null, $data);
        
        return $account_id;
    }
    
    /**
     * Get account balance
     */
    public static function get_account_balance($account_id, $as_of_date = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        $date = $as_of_date ?: date('Y-m-d');
        
        $account = self::get_account($account_id, $t);
        if (!$account) {
            return new WP_Error('not_found', __('Account not found', 'systemforce-erp'));
        }
        
        // Calculate from posted journal entries
        $result = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COALESCE(SUM(jl.debit_amount), 0) as total_debits,
                COALESCE(SUM(jl.credit_amount), 0) as total_credits
             FROM {$wpdb->prefix}sf_journal_lines jl
             JOIN {$wpdb->prefix}sf_journal_entries je ON jl.journal_entry_id = je.id
             WHERE jl.tenant_id = %d 
             AND jl.account_id = %d 
             AND je.status = 'posted'
             AND je.entry_date <= %s",
            $t, $account_id, $date
        ));
        
        // Calculate balance based on normal balance
        if ($account->normal_balance === 'debit') {
            $balance = $result->total_debits - $result->total_credits;
        } else {
            $balance = $result->total_credits - $result->total_debits;
        }
        
        return [
            'account_id' => $account_id,
            'account_code' => $account->account_code,
            'account_name' => $account->account_name,
            'account_type' => $account->account_type,
            'normal_balance' => $account->normal_balance,
            'total_debits' => (float) $result->total_debits,
            'total_credits' => (float) $result->total_credits,
            'balance' => $balance,
            'as_of_date' => $date,
        ];
    }
    
    // =========================================================================
    // JOURNAL ENTRIES (Double-Entry Core)
    // =========================================================================
    
    /**
     * Create a journal entry with lines
     * This is the core of double-entry accounting
     * 
     * @param array $header Entry header data
     * @param array $lines Array of debit/credit lines
     * @return array|WP_Error
     */
    public static function create_journal_entry($header, $lines, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Validate lines - must have at least 2
        if (count($lines) < 2) {
            return new WP_Error('invalid_entry', __('Journal entry must have at least 2 lines', 'systemforce-erp'));
        }
        
        // Validate debits = credits
        $total_debit = 0;
        $total_credit = 0;
        
        foreach ($lines as $line) {
            $total_debit += floatval($line['debit_amount'] ?? 0);
            $total_credit += floatval($line['credit_amount'] ?? 0);
            
            // Each line must have either debit OR credit, not both
            if (($line['debit_amount'] ?? 0) > 0 && ($line['credit_amount'] ?? 0) > 0) {
                return new WP_Error('invalid_line', __('A line cannot have both debit and credit amounts', 'systemforce-erp'));
            }
            
            // Each line must have an amount
            if (($line['debit_amount'] ?? 0) == 0 && ($line['credit_amount'] ?? 0) == 0) {
                return new WP_Error('invalid_line', __('Each line must have a debit or credit amount', 'systemforce-erp'));
            }
            
            // Validate account exists
            $account = self::get_account($line['account_id'], $t);
            if (!$account) {
                return new WP_Error('invalid_account', "Account {$line['account_id']} not found");
            }
        }
        
        // Debits must equal credits
        if (abs($total_debit - $total_credit) > 0.01) {
            return new WP_Error('unbalanced', 
                "Entry is not balanced. Debits: ₦" . number_format($total_debit, 2) . 
                ", Credits: ₦" . number_format($total_credit, 2)
            );
        }
        
        // Get fiscal period
        $entry_date = $header['entry_date'] ?? date('Y-m-d');
        $fiscal = self::get_fiscal_period($entry_date, $t);
        
        if ($fiscal && $fiscal->is_closed) {
            return new WP_Error('period_closed', __('Cannot post to a closed fiscal period', 'systemforce-erp'));
        }
        
        $wpdb->query('START TRANSACTION');
        
        try {
            // Generate entry number
            $entry_number = self::generate_entry_number($t);
            
            // Create header
            $wpdb->insert($wpdb->prefix . 'sf_journal_entries', [
                'tenant_id' => $t,
                'entry_number' => $entry_number,
                'entry_date' => $entry_date,
                'entry_type' => $header['entry_type'] ?? 'standard',
                'source_type' => $header['source_type'] ?? null,
                'source_id' => $header['source_id'] ?? null,
                'source_ref' => $header['source_ref'] ?? null,
                'description' => sanitize_textarea_field($header['description']),
                'total_debit' => $total_debit,
                'total_credit' => $total_credit,
                'status' => $header['auto_post'] ?? false ? 'posted' : 'draft',
                'posted_at' => ($header['auto_post'] ?? false) ? current_time('mysql') : null,
                'posted_by' => ($header['auto_post'] ?? false) ? get_current_user_id() : null,
                'fiscal_year' => $fiscal ? $fiscal->fiscal_year : intval(date('Y')),
                'fiscal_period' => $fiscal ? $fiscal->period_number : intval(date('n')),
                'tags' => isset($header['tags']) ? json_encode($header['tags']) : null,
                'created_by' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            ]);
            
            $entry_id = $wpdb->insert_id;
            
            // Create lines
            $line_number = 1;
            foreach ($lines as $line) {
                $wpdb->insert($wpdb->prefix . 'sf_journal_lines', [
                    'tenant_id' => $t,
                    'journal_entry_id' => $entry_id,
                    'line_number' => $line_number,
                    'account_id' => intval($line['account_id']),
                    'debit_amount' => floatval($line['debit_amount'] ?? 0),
                    'credit_amount' => floatval($line['credit_amount'] ?? 0),
                    'description' => sanitize_text_field($line['description'] ?? ''),
                    'cost_center' => sanitize_text_field($line['cost_center'] ?? ''),
                    'department' => sanitize_text_field($line['department'] ?? ''),
                    'metadata' => isset($line['metadata']) ? json_encode($line['metadata']) : null,
                    'created_at' => current_time('mysql'),
                ]);
                $line_number++;
            }
            
            // If auto-post, update account balances
            if ($header['auto_post'] ?? false) {
                self::update_account_balances_from_entry($entry_id, $t);
            }
            
            $wpdb->query('COMMIT');
            
            self::audit('journal_entry_created', 'journal_entry', $entry_id, null, [
                'entry_number' => $entry_number,
                'total' => $total_debit,
                'lines' => count($lines),
            ]);
            
            return [
                'entry_id' => $entry_id,
                'entry_number' => $entry_number,
                'total_debit' => $total_debit,
                'total_credit' => $total_credit,
                'is_balanced' => true,
                'status' => $header['auto_post'] ?? false ? 'posted' : 'draft',
            ];
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('create_failed', $e->getMessage());
        }
    }
    
    /**
     * Post a draft journal entry
     */
    public static function post_journal_entry($entry_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $entry = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_journal_entries WHERE id = %d AND tenant_id = %d",
            $entry_id, $t
        ));
        
        if (!$entry) {
            return new WP_Error('not_found', __('Journal entry not found', 'systemforce-erp'));
        }
        
        if ($entry->status !== 'draft') {
            return new WP_Error('invalid_status', __('Only draft entries can be posted', 'systemforce-erp'));
        }
        
        if (!$entry->is_balanced) {
            return new WP_Error('unbalanced', __('Cannot post an unbalanced entry', 'systemforce-erp'));
        }
        
        // Check fiscal period
        $fiscal = self::get_fiscal_period($entry->entry_date, $t);
        if ($fiscal && $fiscal->is_closed) {
            return new WP_Error('period_closed', __('Cannot post to a closed fiscal period', 'systemforce-erp'));
        }
        
        $wpdb->update(
            $wpdb->prefix . 'sf_journal_entries',
            [
                'status' => 'posted',
                'posted_at' => current_time('mysql'),
                'posted_by' => get_current_user_id(),
            ],
            ['id' => $entry_id]
        );
        
        // Update account balances
        self::update_account_balances_from_entry($entry_id, $t);
        
        self::audit('journal_entry_posted', 'journal_entry', $entry_id, 
            ['status' => 'draft'], 
            ['status' => 'posted']
        );
        
        return true;
    }
    
    /**
     * Void a journal entry
     */
    public static function void_journal_entry($entry_id, $reason, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $entry = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_journal_entries WHERE id = %d AND tenant_id = %d",
            $entry_id, $t
        ));
        
        if (!$entry) {
            return new WP_Error('not_found', __('Journal entry not found', 'systemforce-erp'));
        }
        
        if ($entry->status === 'voided') {
            return new WP_Error('already_voided', __('Entry is already voided', 'systemforce-erp'));
        }
        
        // Check fiscal period
        $fiscal = self::get_fiscal_period($entry->entry_date, $t);
        if ($fiscal && $fiscal->is_closed) {
            return new WP_Error('period_closed', __('Cannot void entries in a closed fiscal period', 'systemforce-erp'));
        }
        
        $was_posted = $entry->status === 'posted';
        
        $wpdb->update(
            $wpdb->prefix . 'sf_journal_entries',
            [
                'status' => 'voided',
                'voided_at' => current_time('mysql'),
                'voided_by' => get_current_user_id(),
                'void_reason' => sanitize_textarea_field($reason),
            ],
            ['id' => $entry_id]
        );
        
        // If was posted, reverse account balances
        if ($was_posted) {
            self::reverse_account_balances_from_entry($entry_id, $t);
        }
        
        self::audit('journal_entry_voided', 'journal_entry', $entry_id, 
            ['status' => $entry->status], 
            ['status' => 'voided', 'reason' => $reason]
        );
        
        return true;
    }
    
    /**
     * Get journal entry with lines
     */
    public static function get_journal_entry($entry_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $entry = $wpdb->get_row($wpdb->prepare(
            "SELECT je.*, 
                    u1.display_name as created_by_name,
                    u2.display_name as posted_by_name,
                    u3.display_name as voided_by_name
             FROM {$wpdb->prefix}sf_journal_entries je
             LEFT JOIN {$wpdb->users} u1 ON je.created_by = u1.ID
             LEFT JOIN {$wpdb->users} u2 ON je.posted_by = u2.ID
             LEFT JOIN {$wpdb->users} u3 ON je.voided_by = u3.ID
             WHERE je.id = %d AND je.tenant_id = %d",
            $entry_id, $t
        ));
        
        if (!$entry) {
            return null;
        }
        
        // Get lines with account details
        $entry->lines = $wpdb->get_results($wpdb->prepare(
            "SELECT jl.*, la.account_code, la.account_name, la.account_type
             FROM {$wpdb->prefix}sf_journal_lines jl
             JOIN {$wpdb->prefix}sf_ledger_accounts la ON jl.account_id = la.id
             WHERE jl.journal_entry_id = %d
             ORDER BY jl.line_number",
            $entry_id
        ));
        
        return $entry;
    }
    
    /**
     * List journal entries
     */
    public static function list_journal_entries($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $page = max(1, intval($filters['page'] ?? 1));
        $per_page = min(100, max(1, intval($filters['per_page'] ?? 20)));
        $offset = ($page - 1) * $per_page;
        
        $where = "WHERE je.tenant_id = %d";
        $params = [$t];
        
        if (!empty($filters['status'])) {
            $where .= " AND je.status = %s";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['date_from'])) {
            $where .= " AND je.entry_date >= %s";
            $params[] = $filters['date_from'];
        }
        
        if (!empty($filters['date_to'])) {
            $where .= " AND je.entry_date <= %s";
            $params[] = $filters['date_to'];
        }
        
        if (!empty($filters['source_type'])) {
            $where .= " AND je.source_type = %s";
            $params[] = $filters['source_type'];
        }
        
        if (!empty($filters['search'])) {
            $where .= " AND (je.entry_number LIKE %s OR je.description LIKE %s)";
            $search = '%' . $wpdb->esc_like($filters['search']) . '%';
            $params[] = $search;
            $params[] = $search;
        }
        
        $total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_journal_entries je $where",
            $params
        ));
        
        $params[] = $per_page;
        $params[] = $offset;
        
        $entries = $wpdb->get_results($wpdb->prepare(
            "SELECT je.*, u.display_name as created_by_name
             FROM {$wpdb->prefix}sf_journal_entries je
             LEFT JOIN {$wpdb->users} u ON je.created_by = u.ID
             $where
             ORDER BY je.entry_date DESC, je.id DESC
             LIMIT %d OFFSET %d",
            $params
        ));
        
        return [
            'entries' => $entries,
            'total' => (int) $total,
            'page' => $page,
            'per_page' => $per_page,
            'total_pages' => ceil($total / $per_page),
        ];
    }
    
    /**
     * Generate sequential entry number
     */
    private static function generate_entry_number($tenant_id) {
        global $wpdb;
        
        $prefix = 'JE-' . date('Ym') . '-';
        
        $last = $wpdb->get_var($wpdb->prepare(
            "SELECT entry_number FROM {$wpdb->prefix}sf_journal_entries 
             WHERE tenant_id = %d AND entry_number LIKE %s
             ORDER BY id DESC LIMIT 1",
            $tenant_id, $prefix . '%'
        ));
        
        if ($last) {
            $seq = intval(substr($last, -4)) + 1;
        } else {
            $seq = 1;
        }
        
        return $prefix . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }
    
    /**
     * Update account balances from posted entry
     */
    private static function update_account_balances_from_entry($entry_id, $tenant_id) {
        global $wpdb;
        
        $lines = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_journal_lines WHERE journal_entry_id = %d",
            $entry_id
        ));
        
        foreach ($lines as $line) {
            $account = self::get_account($line->account_id, $tenant_id);
            
            if ($account->normal_balance === 'debit') {
                $change = $line->debit_amount - $line->credit_amount;
            } else {
                $change = $line->credit_amount - $line->debit_amount;
            }
            
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}sf_ledger_accounts 
                 SET current_balance = current_balance + %f, updated_at = NOW()
                 WHERE id = %d",
                $change, $line->account_id
            ));
        }
    }
    
    /**
     * Reverse account balances when voiding entry
     */
    private static function reverse_account_balances_from_entry($entry_id, $tenant_id) {
        global $wpdb;
        
        $lines = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_journal_lines WHERE journal_entry_id = %d",
            $entry_id
        ));
        
        foreach ($lines as $line) {
            $account = self::get_account($line->account_id, $tenant_id);
            
            if ($account->normal_balance === 'debit') {
                $change = $line->credit_amount - $line->debit_amount; // Reverse
            } else {
                $change = $line->debit_amount - $line->credit_amount; // Reverse
            }
            
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}sf_ledger_accounts 
                 SET current_balance = current_balance + %f, updated_at = NOW()
                 WHERE id = %d",
                $change, $line->account_id
            ));
        }
    }
    
    // =========================================================================
    // CASH TRANSACTIONS
    // =========================================================================
    
    /**
     * Record a cash transaction with automatic journal entry
     */
    public static function record_cash_transaction($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Get bank account
        $bank_account = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_accounts WHERE id = %d AND tenant_id = %d",
            $data['bank_account_id'], $t
        ));
        
        if (!$bank_account) {
            return new WP_Error('invalid_bank', __('Bank account not found', 'systemforce-erp'));
        }
        
        // Determine direction
        $direction = $data['direction'] ?? ($data['transaction_type'] === 'receipt' ? 'in' : 'out');
        $amount = abs(floatval($data['amount']));
        
        // Calculate balances
        $balance_before = $bank_account->current_balance;
        $balance_after = $direction === 'in' 
            ? $balance_before + $amount 
            : $balance_before - $amount;
        
        // Check for insufficient funds on outflow
        if ($direction === 'out' && $balance_after < 0) {
            return new WP_Error('insufficient_funds', 
                "Insufficient funds. Available: ₦" . number_format($balance_before, 2)
            );
        }
        
        $wpdb->query('START TRANSACTION');
        
        try {
            // Create cash transaction record
            $tx_ref = self::generate_ref('CT');
            
            $wpdb->insert($wpdb->prefix . 'sf_cash_transactions', [
                'tenant_id' => $t,
                'transaction_ref' => $tx_ref,
                'transaction_date' => $data['transaction_date'] ?? current_time('mysql'),
                'transaction_type' => $data['transaction_type'],
                'bank_account_id' => $bank_account->id,
                'amount' => $amount,
                'direction' => $direction,
                'balance_before' => $balance_before,
                'balance_after' => $balance_after,
                'payment_method' => $data['payment_method'] ?? 'cash',
                'payment_reference' => sanitize_text_field($data['payment_reference'] ?? ''),
                'payer_payee' => sanitize_text_field($data['payer_payee'] ?? ''),
                'category' => sanitize_text_field($data['category'] ?? ''),
                'purpose' => sanitize_textarea_field($data['purpose']),
                'source_type' => $data['source_type'] ?? null,
                'source_id' => $data['source_id'] ?? null,
                'source_ref' => $data['source_ref'] ?? null,
                'receipt_url' => esc_url_raw($data['receipt_url'] ?? ''),
                'metadata' => isset($data['metadata']) ? json_encode($data['metadata']) : null,
                'created_by' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            ]);
            
            $cash_tx_id = $wpdb->insert_id;
            
            // Update bank account balance
            $wpdb->update(
                $wpdb->prefix . 'sf_bank_accounts',
                ['current_balance' => $balance_after, 'updated_at' => current_time('mysql')],
                ['id' => $bank_account->id]
            );
            
            // Create journal entry if offset account provided
            $journal_entry_id = null;
            if (!empty($data['offset_account_id'])) {
                $bank_ledger_id = $bank_account->ledger_account_id;
                $offset_account_id = intval($data['offset_account_id']);
                
                // Determine debits and credits
                if ($direction === 'in') {
                    // Cash received: Debit Bank, Credit Revenue/Other
                    $lines = [
                        ['account_id' => $bank_ledger_id, 'debit_amount' => $amount, 'credit_amount' => 0],
                        ['account_id' => $offset_account_id, 'debit_amount' => 0, 'credit_amount' => $amount],
                    ];
                } else {
                    // Cash paid: Debit Expense/Other, Credit Bank
                    $lines = [
                        ['account_id' => $offset_account_id, 'debit_amount' => $amount, 'credit_amount' => 0],
                        ['account_id' => $bank_ledger_id, 'debit_amount' => 0, 'credit_amount' => $amount],
                    ];
                }
                
                $je_result = self::create_journal_entry([
                    'entry_date' => date('Y-m-d', strtotime($data['transaction_date'] ?? 'now')),
                    'description' => $data['purpose'],
                    'source_type' => 'cash_transaction',
                    'source_id' => $cash_tx_id,
                    'source_ref' => $tx_ref,
                    'auto_post' => true,
                ], $lines, $t);
                
                if (!is_wp_error($je_result)) {
                    $journal_entry_id = $je_result['entry_id'];
                    
                    $wpdb->update(
                        $wpdb->prefix . 'sf_cash_transactions',
                        ['journal_entry_id' => $journal_entry_id],
                        ['id' => $cash_tx_id]
                    );
                }
            }
            
            $wpdb->query('COMMIT');
            
            self::audit('cash_transaction_created', 'cash_transaction', $cash_tx_id, null, [
                'amount' => $amount,
                'direction' => $direction,
                'bank_account' => $bank_account->account_name,
            ]);
            
            return [
                'transaction_id' => $cash_tx_id,
                'transaction_ref' => $tx_ref,
                'amount' => $amount,
                'direction' => $direction,
                'balance_before' => $balance_before,
                'balance_after' => $balance_after,
                'journal_entry_id' => $journal_entry_id,
            ];
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('transaction_failed', $e->getMessage());
        }
    }
    
    /**
     * Transfer between accounts
     */
    public static function internal_transfer($from_bank_id, $to_bank_id, $amount, $description, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $from_bank = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_accounts WHERE id = %d AND tenant_id = %d",
            $from_bank_id, $t
        ));
        
        $to_bank = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_bank_accounts WHERE id = %d AND tenant_id = %d",
            $to_bank_id, $t
        ));
        
        if (!$from_bank || !$to_bank) {
            return new WP_Error('invalid_accounts', __('One or both bank accounts not found', 'systemforce-erp'));
        }
        
        if ($from_bank->current_balance < $amount) {
            return new WP_Error('insufficient_funds', 
                "Insufficient funds in {$from_bank->account_name}. Available: ₦" . number_format($from_bank->current_balance, 2)
            );
        }
        
        $wpdb->query('START TRANSACTION');
        
        try {
            $transfer_ref = self::generate_ref('TRF');
            
            // Record outgoing transaction
            $from_balance_before = $from_bank->current_balance;
            $from_balance_after = $from_balance_before - $amount;
            
            $wpdb->insert($wpdb->prefix . 'sf_cash_transactions', [
                'tenant_id' => $t,
                'transaction_ref' => $transfer_ref . '-OUT',
                'transaction_date' => current_time('mysql'),
                'transaction_type' => 'transfer',
                'bank_account_id' => $from_bank->id,
                'amount' => $amount,
                'direction' => 'out',
                'balance_before' => $from_balance_before,
                'balance_after' => $from_balance_after,
                'payment_method' => 'transfer',
                'payer_payee' => $to_bank->account_name,
                'purpose' => "Transfer to {$to_bank->account_name}: $description",
                'source_type' => 'internal_transfer',
                'metadata' => json_encode(['to_bank_id' => $to_bank->id, 'transfer_ref' => $transfer_ref]),
                'created_by' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            ]);
            
            // Record incoming transaction
            $to_balance_before = $to_bank->current_balance;
            $to_balance_after = $to_balance_before + $amount;
            
            $wpdb->insert($wpdb->prefix . 'sf_cash_transactions', [
                'tenant_id' => $t,
                'transaction_ref' => $transfer_ref . '-IN',
                'transaction_date' => current_time('mysql'),
                'transaction_type' => 'transfer',
                'bank_account_id' => $to_bank->id,
                'amount' => $amount,
                'direction' => 'in',
                'balance_before' => $to_balance_before,
                'balance_after' => $to_balance_after,
                'payment_method' => 'transfer',
                'payer_payee' => $from_bank->account_name,
                'purpose' => "Transfer from {$from_bank->account_name}: $description",
                'source_type' => 'internal_transfer',
                'metadata' => json_encode(['from_bank_id' => $from_bank->id, 'transfer_ref' => $transfer_ref]),
                'created_by' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            ]);
            
            // Update bank balances
            $wpdb->update($wpdb->prefix . 'sf_bank_accounts', 
                ['current_balance' => $from_balance_after], ['id' => $from_bank->id]);
            $wpdb->update($wpdb->prefix . 'sf_bank_accounts', 
                ['current_balance' => $to_balance_after], ['id' => $to_bank->id]);
            
            // Create journal entry
            if ($from_bank->ledger_account_id && $to_bank->ledger_account_id) {
                self::create_journal_entry([
                    'description' => "Internal transfer: $description",
                    'source_type' => 'internal_transfer',
                    'source_ref' => $transfer_ref,
                    'auto_post' => true,
                ], [
                    ['account_id' => $to_bank->ledger_account_id, 'debit_amount' => $amount, 'credit_amount' => 0],
                    ['account_id' => $from_bank->ledger_account_id, 'debit_amount' => 0, 'credit_amount' => $amount],
                ], $t);
            }
            
            $wpdb->query('COMMIT');
            
            self::audit('internal_transfer', 'transfer', null, null, [
                'from' => $from_bank->account_name,
                'to' => $to_bank->account_name,
                'amount' => $amount,
            ]);
            
            return [
                'transfer_ref' => $transfer_ref,
                'amount' => $amount,
                'from_account' => $from_bank->account_name,
                'from_new_balance' => $from_balance_after,
                'to_account' => $to_bank->account_name,
                'to_new_balance' => $to_balance_after,
            ];
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('transfer_failed', $e->getMessage());
        }
    }
    
    /**
     * List cash transactions
     */
    public static function list_cash_transactions($filters = [], $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $page = max(1, intval($filters['page'] ?? 1));
        $per_page = min(100, max(1, intval($filters['per_page'] ?? 20)));
        $offset = ($page - 1) * $per_page;
        
        $where = "WHERE ct.tenant_id = %d";
        $params = [$t];
        
        if (!empty($filters['bank_account_id'])) {
            $where .= " AND ct.bank_account_id = %d";
            $params[] = intval($filters['bank_account_id']);
        }
        
        if (!empty($filters['transaction_type'])) {
            $where .= " AND ct.transaction_type = %s";
            $params[] = $filters['transaction_type'];
        }
        
        if (!empty($filters['direction'])) {
            $where .= " AND ct.direction = %s";
            $params[] = $filters['direction'];
        }
        
        if (!empty($filters['date_from'])) {
            $where .= " AND DATE(ct.transaction_date) >= %s";
            $params[] = $filters['date_from'];
        }
        
        if (!empty($filters['date_to'])) {
            $where .= " AND DATE(ct.transaction_date) <= %s";
            $params[] = $filters['date_to'];
        }
        
        $total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_cash_transactions ct $where",
            $params
        ));
        
        $params[] = $per_page;
        $params[] = $offset;
        
        $transactions = $wpdb->get_results($wpdb->prepare(
            "SELECT ct.*, ba.account_name as bank_name, ba.bank_name as bank_institution
             FROM {$wpdb->prefix}sf_cash_transactions ct
             LEFT JOIN {$wpdb->prefix}sf_bank_accounts ba ON ct.bank_account_id = ba.id
             $where
             ORDER BY ct.transaction_date DESC, ct.id DESC
             LIMIT %d OFFSET %d",
            $params
        ));
        
        return [
            'transactions' => $transactions,
            'total' => (int) $total,
            'page' => $page,
            'per_page' => $per_page,
        ];
    }
    
    // =========================================================================
    // BANK ACCOUNTS
    // =========================================================================
    
    /**
     * Get all bank accounts
     */
    public static function get_bank_accounts($tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT ba.*, la.account_code as ledger_code, la.account_name as ledger_name
             FROM {$wpdb->prefix}sf_bank_accounts ba
             LEFT JOIN {$wpdb->prefix}sf_ledger_accounts la ON ba.ledger_account_id = la.id
             WHERE ba.tenant_id = %d AND ba.is_active = 1
             ORDER BY ba.is_primary DESC, ba.account_name",
            $t
        ));
    }
    
    /**
     * Create bank account
     */
    public static function create_bank_account($data, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        // Create ledger account for this bank
        $ledger_code = '113' . str_pad($wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_bank_accounts WHERE tenant_id = %d",
            $t
        )) + 1, 1, '0', STR_PAD_LEFT);
        
        $ledger_id = self::create_account([
            'account_code' => $ledger_code,
            'account_name' => 'Bank - ' . $data['account_name'],
            'account_type' => 'asset',
            'account_subtype' => 'bank',
        ], $t);
        
        if (is_wp_error($ledger_id)) {
            return $ledger_id;
        }
        
        $wpdb->insert($wpdb->prefix . 'sf_bank_accounts', [
            'tenant_id' => $t,
            'account_name' => sanitize_text_field($data['account_name']),
            'bank_name' => sanitize_text_field($data['bank_name']),
            'account_number' => sanitize_text_field($data['account_number']),
            'account_type' => $data['account_type'] ?? 'current',
            'currency' => $data['currency'] ?? 'NGN',
            'opening_balance' => floatval($data['opening_balance'] ?? 0),
            'current_balance' => floatval($data['opening_balance'] ?? 0),
            'ledger_account_id' => $ledger_id,
            'is_primary' => ($data['is_primary'] ?? false) ? 1 : 0,
            'is_active' => 1,
            'created_at' => current_time('mysql'),
        ]);
        
        $bank_id = $wpdb->insert_id;
        
        // Link ledger to bank
        $wpdb->update($wpdb->prefix . 'sf_ledger_accounts', [
            'is_bank_account' => 1,
            'bank_account_id' => $bank_id,
            'current_balance' => floatval($data['opening_balance'] ?? 0),
        ], ['id' => $ledger_id]);
        
        // Create opening balance journal entry if needed
        if (($data['opening_balance'] ?? 0) > 0) {
            $equity_account = self::get_account('3100', $t); // Owner's Capital
            if ($equity_account) {
                self::create_journal_entry([
                    'description' => "Opening balance for {$data['account_name']}",
                    'entry_type' => 'opening',
                    'source_type' => 'bank_account',
                    'source_id' => $bank_id,
                    'auto_post' => true,
                ], [
                    ['account_id' => $ledger_id, 'debit_amount' => $data['opening_balance'], 'credit_amount' => 0],
                    ['account_id' => $equity_account->id, 'debit_amount' => 0, 'credit_amount' => $data['opening_balance']],
                ], $t);
            }
        }
        
        return $bank_id;
    }
    
    // =========================================================================
    // FINANCIAL REPORTS
    // =========================================================================
    
    /**
     * Get Trial Balance
     */
    public static function get_trial_balance($as_of_date = null, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        $date = $as_of_date ?: date('Y-m-d');
        
        $accounts = $wpdb->get_results($wpdb->prepare(
            "SELECT la.*, 
                    COALESCE(SUM(jl.debit_amount), 0) as total_debits,
                    COALESCE(SUM(jl.credit_amount), 0) as total_credits
             FROM {$wpdb->prefix}sf_ledger_accounts la
             LEFT JOIN {$wpdb->prefix}sf_journal_lines jl ON la.id = jl.account_id
             LEFT JOIN {$wpdb->prefix}sf_journal_entries je ON jl.journal_entry_id = je.id 
                 AND je.status = 'posted' AND je.entry_date <= %s
             WHERE la.tenant_id = %d AND la.is_active = 1 AND la.account_subtype != 'header'
             GROUP BY la.id
             HAVING total_debits > 0 OR total_credits > 0
             ORDER BY la.account_code",
            $date, $t
        ));
        
        $total_debit = 0;
        $total_credit = 0;
        
        foreach ($accounts as $acc) {
            if ($acc->normal_balance === 'debit') {
                $acc->balance = $acc->total_debits - $acc->total_credits;
                if ($acc->balance >= 0) {
                    $acc->debit_balance = $acc->balance;
                    $acc->credit_balance = 0;
                } else {
                    $acc->debit_balance = 0;
                    $acc->credit_balance = abs($acc->balance);
                }
            } else {
                $acc->balance = $acc->total_credits - $acc->total_debits;
                if ($acc->balance >= 0) {
                    $acc->credit_balance = $acc->balance;
                    $acc->debit_balance = 0;
                } else {
                    $acc->credit_balance = 0;
                    $acc->debit_balance = abs($acc->balance);
                }
            }
            
            $total_debit += $acc->debit_balance;
            $total_credit += $acc->credit_balance;
        }
        
        return [
            'as_of_date' => $date,
            'accounts' => $accounts,
            'total_debit' => $total_debit,
            'total_credit' => $total_credit,
            'is_balanced' => abs($total_debit - $total_credit) < 0.01,
            'difference' => $total_debit - $total_credit,
        ];
    }
    
    /**
     * Get Account Statement
     */
    public static function get_account_statement($account_id, $date_from, $date_to, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $account = self::get_account($account_id, $t);
        if (!$account) {
            return new WP_Error('not_found', __('Account not found', 'systemforce-erp'));
        }
        
        // Opening balance (before date_from)
        $opening = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COALESCE(SUM(jl.debit_amount), 0) as debits,
                COALESCE(SUM(jl.credit_amount), 0) as credits
             FROM {$wpdb->prefix}sf_journal_lines jl
             JOIN {$wpdb->prefix}sf_journal_entries je ON jl.journal_entry_id = je.id
             WHERE jl.tenant_id = %d AND jl.account_id = %d 
             AND je.status = 'posted' AND je.entry_date < %s",
            $t, $account_id, $date_from
        ));
        
        $opening_balance = $account->normal_balance === 'debit' 
            ? $opening->debits - $opening->credits 
            : $opening->credits - $opening->debits;
        
        // Transactions in period
        $transactions = $wpdb->get_results($wpdb->prepare(
            "SELECT je.entry_date, je.entry_number, je.description,
                    jl.debit_amount, jl.credit_amount, jl.description as line_description
             FROM {$wpdb->prefix}sf_journal_lines jl
             JOIN {$wpdb->prefix}sf_journal_entries je ON jl.journal_entry_id = je.id
             WHERE jl.tenant_id = %d AND jl.account_id = %d 
             AND je.status = 'posted' 
             AND je.entry_date BETWEEN %s AND %s
             ORDER BY je.entry_date, je.id",
            $t, $account_id, $date_from, $date_to
        ));
        
        // Calculate running balance
        $running_balance = $opening_balance;
        foreach ($transactions as $tx) {
            if ($account->normal_balance === 'debit') {
                $running_balance += $tx->debit_amount - $tx->credit_amount;
            } else {
                $running_balance += $tx->credit_amount - $tx->debit_amount;
            }
            $tx->running_balance = $running_balance;
        }
        
        return [
            'account' => $account,
            'date_from' => $date_from,
            'date_to' => $date_to,
            'opening_balance' => $opening_balance,
            'transactions' => $transactions,
            'closing_balance' => $running_balance,
        ];
    }
    
    /**
     * Get cash flow summary
     */
    public static function get_cash_flow_summary($period = 'month', $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        switch ($period) {
            case 'day':
                $date_filter = "DATE(transaction_date) = CURDATE()";
                break;
            case 'week':
                $date_filter = "transaction_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                break;
            case 'month':
                $date_filter = "transaction_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
                break;
            case 'quarter':
                $date_filter = "transaction_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)";
                break;
            case 'year':
                $date_filter = "transaction_date >= DATE_SUB(CURDATE(), INTERVAL 365 DAY)";
                break;
            default:
                $date_filter = "transaction_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
        }
        
        // Total inflows and outflows
        $summary = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                SUM(CASE WHEN direction = 'in' THEN amount ELSE 0 END) as total_inflow,
                SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END) as total_outflow,
                COUNT(*) as transaction_count
             FROM {$wpdb->prefix}sf_cash_transactions 
             WHERE tenant_id = %d AND $date_filter",
            $t
        ));
        
        // By category
        $by_category = $wpdb->get_results($wpdb->prepare(
            "SELECT category, direction,
                    SUM(amount) as total,
                    COUNT(*) as count
             FROM {$wpdb->prefix}sf_cash_transactions 
             WHERE tenant_id = %d AND $date_filter
             GROUP BY category, direction
             ORDER BY total DESC",
            $t
        ));
        
        // Daily trend
        $daily_trend = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE(transaction_date) as date,
                    SUM(CASE WHEN direction = 'in' THEN amount ELSE 0 END) as inflow,
                    SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END) as outflow
             FROM {$wpdb->prefix}sf_cash_transactions 
             WHERE tenant_id = %d AND $date_filter
             GROUP BY DATE(transaction_date)
             ORDER BY date",
            $t
        ));
        
        // Current bank balances
        $bank_balances = self::get_bank_accounts($t);
        $total_cash = array_sum(array_column($bank_balances, 'current_balance'));
        
        return [
            'period' => $period,
            'total_inflow' => (float) ($summary->total_inflow ?? 0),
            'total_outflow' => (float) ($summary->total_outflow ?? 0),
            'net_cash_flow' => (float) (($summary->total_inflow ?? 0) - ($summary->total_outflow ?? 0)),
            'transaction_count' => (int) ($summary->transaction_count ?? 0),
            'current_cash_balance' => $total_cash,
            'bank_accounts' => $bank_balances,
            'by_category' => $by_category,
            'daily_trend' => $daily_trend,
        ];
    }
    
    // =========================================================================
    // FISCAL PERIODS
    // =========================================================================
    
    /**
     * Get fiscal period for a date
     */
    public static function get_fiscal_period($date, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_fiscal_periods 
             WHERE tenant_id = %d AND %s BETWEEN start_date AND end_date",
            $t, $date
        ));
    }
    
    /**
     * Close fiscal period
     */
    public static function close_fiscal_period($period_id, $tenant_id = null) {
        global $wpdb;
        $t = $tenant_id ?: self::tenant_id();
        
        $period = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}sf_fiscal_periods WHERE id = %d AND tenant_id = %d",
            $period_id, $t
        ));
        
        if (!$period) {
            return new WP_Error('not_found', __('Fiscal period not found', 'systemforce-erp'));
        }
        
        if ($period->is_closed) {
            return new WP_Error('already_closed', __('Period is already closed', 'systemforce-erp'));
        }
        
        // Check for unposted entries
        $unposted = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sf_journal_entries 
             WHERE tenant_id = %d AND status = 'draft' 
             AND entry_date BETWEEN %s AND %s",
            $t, $period->start_date, $period->end_date
        ));
        
        if ($unposted > 0) {
            return new WP_Error('unposted_entries', "Cannot close period with $unposted unposted journal entries");
        }
        
        $wpdb->update($wpdb->prefix . 'sf_fiscal_periods', [
            'is_closed' => 1,
            'closed_by' => get_current_user_id(),
            'closed_at' => current_time('mysql'),
        ], ['id' => $period_id]);
        
        self::audit('fiscal_period_closed', 'fiscal_period', $period_id, null, [
            'period' => $period->period_name,
        ]);
        
        return true;
    }
    
    // =========================================================================
    // UTILITIES
    // =========================================================================
    
    /**
     * Audit log
     */
    private static function audit($action, $entity_type, $entity_id, $old_values, $new_values) {
        global $wpdb;
        
        $wpdb->insert($wpdb->prefix . 'sf_ledger_audit', [
            'tenant_id' => self::tenant_id(),
            'action' => $action,
            'entity_type' => $entity_type,
            'entity_id' => $entity_id,
            'old_values' => $old_values ? json_encode($old_values) : null,
            'new_values' => $new_values ? json_encode($new_values) : null,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'user_id' => get_current_user_id(),
            'created_at' => current_time('mysql'),
        ]);
    }
    
    /**
     * Create daily balance snapshots (cron)
     */
    public static function create_daily_snapshots() {
        global $wpdb;
        
        $tenants = $wpdb->get_col("SELECT id FROM {$wpdb->prefix}sf_tenants WHERE status = 'active'");
        $today = date('Y-m-d');
        
        foreach ($tenants as $tenant_id) {
            $accounts = self::get_chart_of_accounts($tenant_id);
            
            foreach ($accounts as $account) {
                if ($account->account_subtype === 'header') continue;
                
                $balance = self::get_account_balance($account->id, $today, $tenant_id);
                if (is_wp_error($balance)) continue;
                
                $wpdb->replace($wpdb->prefix . 'sf_ledger_balances', [
                    'tenant_id' => $tenant_id,
                    'account_id' => $account->id,
                    'period_date' => $today,
                    'period_type' => 'daily',
                    'opening_balance' => $account->current_balance - ($balance['total_debits'] - $balance['total_credits']),
                    'total_debits' => $balance['total_debits'],
                    'total_credits' => $balance['total_credits'],
                    'closing_balance' => $balance['balance'],
                    'created_at' => current_time('mysql'),
                ]);
            }
        }
    }
}
