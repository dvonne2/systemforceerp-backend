<?php
/**
 * SystemForce ERP Database Helper
 * 
 * Provides safe database operations with error handling and logging
 * 
 * @package SystemForce_ERP
 * @since 5.3.3
 */

if (!defined('ABSPATH')) exit;

class SF_DB {
    
    /**
     * Insert with error handling
     *
     * @param string $table Table name (without prefix)
     * @param array  $data  Data to insert
     * @param array  $format Format strings
     * @return int|WP_Error Insert ID or error
     */
    public static function insert(string $table, array $data, array $format = []): int|WP_Error {
        global $wpdb;
        
        $table_name = $wpdb->prefix . $table;
        
        $result = $wpdb->insert($table_name, $data, $format ?: null);
        
        if ($result === false) {
            $error = $wpdb->last_error ?: __('Unknown database error', 'systemforce-erp');
            SF_Logger::error('Database insert failed', [
                'table' => $table,
                'error' => $error,
                'data_keys' => array_keys($data)
            ]);
            return new WP_Error('db_insert_error', $error);
        }
        
        $insert_id = $wpdb->insert_id;
        
        if (!$insert_id) {
            SF_Logger::warning('Insert succeeded but no ID returned', [
                'table' => $table
            ]);
            return new WP_Error('db_no_insert_id', __('Insert succeeded but no ID returned', 'systemforce-erp'));
        }
        
        return $insert_id;
    }
    
    /**
     * Update with error handling
     *
     * @param string $table  Table name (without prefix)
     * @param array  $data   Data to update
     * @param array  $where  Where conditions
     * @param array  $format Data format
     * @param array  $where_format Where format
     * @return int|WP_Error Rows affected or error
     */
    public static function update(
        string $table,
        array $data,
        array $where,
        array $format = [],
        array $where_format = []
    ): int|WP_Error {
        global $wpdb;
        
        $table_name = $wpdb->prefix . $table;
        
        $result = $wpdb->update(
            $table_name,
            $data,
            $where,
            $format ?: null,
            $where_format ?: null
        );
        
        if ($result === false) {
            $error = $wpdb->last_error ?: __('Unknown database error', 'systemforce-erp');
            SF_Logger::error('Database update failed', [
                'table' => $table,
                'error' => $error,
                'where' => $where
            ]);
            return new WP_Error('db_update_error', $error);
        }
        
        return $result;
    }
    
    /**
     * Delete with error handling
     *
     * @param string $table  Table name (without prefix)
     * @param array  $where  Where conditions
     * @param array  $where_format Format strings
     * @return int|WP_Error Rows affected or error
     */
    public static function delete(string $table, array $where, array $where_format = []): int|WP_Error {
        global $wpdb;
        
        $table_name = $wpdb->prefix . $table;
        
        $result = $wpdb->delete($table_name, $where, $where_format ?: null);
        
        if ($result === false) {
            $error = $wpdb->last_error ?: __('Unknown database error', 'systemforce-erp');
            SF_Logger::error('Database delete failed', [
                'table' => $table,
                'error' => $error,
                'where' => $where
            ]);
            return new WP_Error('db_delete_error', $error);
        }
        
        return $result;
    }
    
    /**
     * Get single row with error handling
     *
     * @param string $query Prepared query
     * @param mixed  ...$args Query arguments
     * @return object|null|WP_Error Row object, null if not found, or error
     */
    public static function get_row(string $query, ...$args) {
        global $wpdb;
        
        if (!empty($args)) {
            $query = $wpdb->prepare($query, ...$args);
        }
        
        $result = $wpdb->get_row($query);
        
        if ($wpdb->last_error) {
            SF_Logger::error('Database get_row failed', [
                'error' => $wpdb->last_error,
                'query' => $query
            ]);
            return new WP_Error('db_query_error', $wpdb->last_error);
        }
        
        return $result;
    }
    
    /**
     * Get multiple rows with error handling
     *
     * @param string $query Prepared query
     * @param mixed  ...$args Query arguments
     * @return array|WP_Error Array of rows or error
     */
    public static function get_results(string $query, ...$args): array|WP_Error {
        global $wpdb;
        
        if (!empty($args)) {
            $query = $wpdb->prepare($query, ...$args);
        }
        
        $result = $wpdb->get_results($query);
        
        if ($wpdb->last_error) {
            SF_Logger::error('Database get_results failed', [
                'error' => $wpdb->last_error,
                'query' => $query
            ]);
            return new WP_Error('db_query_error', $wpdb->last_error);
        }
        
        return $result ?: [];
    }
    
    /**
     * Get single value with error handling
     *
     * @param string $query Prepared query
     * @param mixed  ...$args Query arguments
     * @return mixed|WP_Error Value or error
     */
    public static function get_var(string $query, ...$args): mixed {
        global $wpdb;
        
        if (!empty($args)) {
            $query = $wpdb->prepare($query, ...$args);
        }
        
        $result = $wpdb->get_var($query);
        
        if ($wpdb->last_error) {
            SF_Logger::error('Database get_var failed', [
                'error' => $wpdb->last_error,
                'query' => $query
            ]);
            return new WP_Error('db_query_error', $wpdb->last_error);
        }
        
        return $result;
    }
    
    /**
     * Execute raw query with error handling
     *
     * @param string $query Query to execute
     * @return int|bool|WP_Error Result or error
     */
    public static function query(string $query): int|bool|WP_Error {
        global $wpdb;
        
        $result = $wpdb->query($query);
        
        if ($result === false) {
            $error = $wpdb->last_error ?: __('Query execution failed', 'systemforce-erp');
            SF_Logger::error('Database query failed', [
                'error' => $error,
                'query' => substr($query, 0, 200)
            ]);
            return new WP_Error('db_query_error', $error);
        }
        
        return $result;
    }
    
    /**
     * Execute in transaction
     *
     * @param callable $callback Callback to execute
     * @return mixed|WP_Error Result of callback or error
     */
    public static function transaction(callable $callback): mixed {
        global $wpdb;
        
        $wpdb->query('START TRANSACTION');
        
        try {
            $result = $callback($wpdb);
            
            if (is_wp_error($result)) {
                $wpdb->query('ROLLBACK');
                return $result;
            }
            
            $wpdb->query('COMMIT');
            return $result;
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            SF_Logger::error('Transaction failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return new WP_Error('transaction_error', $e->getMessage());
        }
    }
    
    /**
     * Batch insert with error handling
     *
     * @param string $table   Table name
     * @param array  $columns Column names
     * @param array  $rows    Array of row data
     * @param int    $batch_size Rows per batch
     * @return int|WP_Error Total inserted or error
     */
    public static function batch_insert(
        string $table,
        array $columns,
        array $rows,
        int $batch_size = 100
    ): int|WP_Error {
        global $wpdb;
        
        if (empty($rows)) {
            return 0;
        }
        
        $table_name = $wpdb->prefix . $table;
        $total_inserted = 0;
        
        $chunks = array_chunk($rows, $batch_size);
        
        foreach ($chunks as $chunk) {
            $placeholders = [];
            $values = [];
            
            foreach ($chunk as $row) {
                $row_placeholders = [];
                foreach ($columns as $col) {
                    $value = $row[$col] ?? null;
                    $values[] = $value;
                    $row_placeholders[] = is_numeric($value) ? '%d' : '%s';
                }
                $placeholders[] = '(' . implode(',', $row_placeholders) . ')';
            }
            
            $columns_str = '`' . implode('`,`', $columns) . '`';
            $query = "INSERT INTO {$table_name} ({$columns_str}) VALUES " . implode(',', $placeholders);
            
            $result = $wpdb->query($wpdb->prepare($query, $values));
            
            if ($result === false) {
                SF_Logger::error('Batch insert failed', [
                    'table' => $table,
                    'error' => $wpdb->last_error,
                    'batch_size' => count($chunk)
                ]);
                return new WP_Error('db_batch_insert_error', $wpdb->last_error);
            }
            
            $total_inserted += $result;
        }
        
        return $total_inserted;
    }
    
    /**
     * Safely get or create record
     *
     * @param string $table   Table name
     * @param array  $where   Conditions to find existing
     * @param array  $data    Data to insert if not found
     * @param array  $format  Data format
     * @return object|WP_Error Existing or new record
     */
    public static function get_or_create(
        string $table,
        array $where,
        array $data,
        array $format = []
    ) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . $table;
        
        // Build WHERE clause
        $conditions = [];
        $values = [];
        foreach ($where as $col => $val) {
            $conditions[] = "`{$col}` = " . (is_numeric($val) ? '%d' : '%s');
            $values[] = $val;
        }
        
        $where_clause = implode(' AND ', $conditions);
        $query = "SELECT * FROM {$table_name} WHERE {$where_clause} LIMIT 1";
        
        $existing = $wpdb->get_row($wpdb->prepare($query, $values));
        
        if ($existing) {
            return $existing;
        }
        
        // Insert new record
        $insert_data = array_merge($where, $data);
        $result = self::insert($table, $insert_data, $format);
        
        if (is_wp_error($result)) {
            return $result;
        }
        
        // Return the new record
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table_name} WHERE id = %d",
            $result
        ));
    }
    
    /**
     * Check if record exists
     *
     * @param string $table Table name
     * @param array  $where Conditions
     * @return bool
     */
    public static function exists(string $table, array $where): bool {
        global $wpdb;
        
        $table_name = $wpdb->prefix . $table;
        
        $conditions = [];
        $values = [];
        foreach ($where as $col => $val) {
            $conditions[] = "`{$col}` = " . (is_numeric($val) ? '%d' : '%s');
            $values[] = $val;
        }
        
        $where_clause = implode(' AND ', $conditions);
        
        $result = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$table_name} WHERE {$where_clause} LIMIT 1",
            $values
        ));
        
        return (bool) $result;
    }
    
    /**
     * Get count with conditions
     *
     * @param string $table Table name
     * @param array  $where Conditions
     * @return int
     */
    public static function count(string $table, array $where = []): int {
        global $wpdb;
        
        $table_name = $wpdb->prefix . $table;
        
        if (empty($where)) {
            return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table_name}");
        }
        
        $conditions = [];
        $values = [];
        foreach ($where as $col => $val) {
            $conditions[] = "`{$col}` = " . (is_numeric($val) ? '%d' : '%s');
            $values[] = $val;
        }
        
        $where_clause = implode(' AND ', $conditions);
        
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table_name} WHERE {$where_clause}",
            $values
        ));
    }
}
