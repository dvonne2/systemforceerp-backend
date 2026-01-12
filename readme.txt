=== SystemForce ERP - Multi-Tenant ===
Contributors: SystemForce
Tags: erp, multi-tenant, saas, cod, ecommerce, delivery, webhook, forms, api, profit-first, accounting, invoicing, cogs, profit-loss, cashflow, balance-sheet, taxation, vat, paye, wht, loans, capital, operating-costs, inventory-valuation, financial-controls, revenue-recognition, inventory, warehouse, sku, bank-matching, da-reconciliation
Requires at least: 5.8
Tested up to: 6.4
Requires PHP: 7.4
Stable tag: 5.0.0
License: GPLv2 or later

Complete multi-tenant ERP system for COD e-commerce operations. Full financial stack with Phase 1 COD Decentralized Inventory.

== Description ==

SystemForce ERP is a complete multi-tenant Enterprise Resource Planning system designed for Cash-on-Delivery e-commerce businesses operating in Nigeria.

**NEW in v5.0.0 - Phase 1 COD Decentralized Inventory (PRODUCTION GATE):**

This is a complete inventory overhaul turning inventory from "UI illusion" into backend-enforced, auditable, COD-safe truth.

**Core Principles Enforced:**
- ✅ No reservation logic
- ✅ Delivery moves stock to DELIVERED_PENDING_REMITTANCE (NOT deducted!)
- ✅ Final deduction ONLY after bank credit is matched & amount validated
- ✅ Returns flow: DA → Central ONLY (no DA→DA transfers)
- ✅ Always deduct at SKU level (bundles explode to SKUs)

**1. Warehouse Topology:**
- Central Warehouse as distinct entity
- Each DA has exactly one warehouse
- All movements reference from/to warehouse IDs

**2. Inventory State Machine:**
- AVAILABLE, BUFFER, CROSS_DOCK, DELIVERED_PENDING_REMITTANCE, RETURNS, DAMAGED
- Backend-enforced state transitions
- Invalid transitions hard-blocked

**3. SKU-Level Truth:**
- SKUs are the lowest unit of inventory (not products/bundles)
- Orders explode to immutable order_sku_lines
- Inventory deduction iterates SKUs only

**4. Delivery ≠ Deduction (COD CORE):**
- Delivery moves stock to DELIVERED_PENDING_REMITTANCE
- No inventory deducted on delivery
- No revenue recognized before bank confirmation

**5. Bank Credit → Order → SKU Engine:**
- Bank transaction import (manual, CSV, webhook)
- Order matching (single + bulk remittance)
- Amount validation (underpayment blocks deduction!)

**6. Final Deduction (Point of No Return):**
- Only on bank confirmation + amount match
- Deduction tied to bank_txn_id + order_number + SKU IDs
- Reversing bank match does NOT undo inventory deduction

**7. Returns Direction Enforcement:**
- Failed deliveries → RETURNS state
- DA → Central is ONLY allowed return path
- DA→DA transfers BLOCKED

**8. DA Reconciliation & Limits:**
- Per-DA daily snapshots (opening/issued/delivered/returned/closing)
- Cash exposure tracking
- Configurable limits (stock qty/value, cash exposure, pending days)
- Auto-block when limits exceeded

**Pricing Engine for Bundles:**
- Separate pricing from inventory composition
- Rules-driven pricing (e.g., "3 items = ₦32,750" but "3 pomades = ₦42,750")
- Tenant-configurable substitution rules
- Price lock at order finalization

**Phase 1 Inventory Endpoints:**
- GET/POST /warehouses - Warehouse management
- POST /delivery-agents/{id}/warehouse/provision - DA warehouse provisioning
- GET/POST/PUT /skus - SKU management
- GET/POST /bundles - Bundle management
- GET /inventory/balances - Current balances by warehouse/SKU/state
- GET /inventory/movements - Movement ledger
- POST /inventory/receive - Receive at central
- POST /inventory/issue-to-da - Issue to DA (checks limits)
- POST /inventory/return-to-central - Return from DA
- POST /orders/{id}/finalize-skus - Finalize order SKU composition
- GET /orders/{id}/skus - Get order's exploded SKUs
- POST /orders/{id}/delivered - Record delivery (moves to DELIVERED_PENDING)
- POST /orders/{id}/failed-delivery - Record failed delivery
- GET/POST /bank/transactions - Bank transaction management
- GET /bank/transactions/{id}/suggest-matches - Match suggestions
- POST /bank/matches/propose - Propose order-to-bank match
- POST /bank/matches/{id}/confirm - Confirm match (TRIGGERS DEDUCTION)
- POST /bank/matches/{id}/reject - Reject match
- POST /bank/matches/{id}/reverse - Reverse confirmed match
- GET /delivery-agents/{id}/exposure - DA stock + cash exposure
- GET /delivery-agents/{id}/stock - DA current stock
- GET /delivery-agents/{id}/reconciliation - DA reconciliation history
- GET/PUT /delivery-agents/{id}/limits - DA limits management
- POST /reconciliation/run-daily - Run daily reconciliation
- GET/POST /pricing/plans - Pricing plan management
- POST /pricing/compute - Compute price for SKU composition
- POST /orders/{id}/lock-price - Lock order price
- GET /cod/receivables - COD receivables list
- GET /cod/aging - COD aging report

**ACCEPTANCE TESTS (All Must Pass):**
1. "Show all SKUs physically held by DA X right now" → Single query
2. Try AVAILABLE → DAMAGED directly → System rejects
3. "Which SKUs were in Order #12345?" → Returns exact SKU IDs + quantities
4. Deliver an order → inventory exists but not available for reuse
5. Pay ₦25k for ₦32k order → inventory NOT deducted
6. Reverse a bank match → system refuses inventory deletion
7. Attempt DA → DA transfer → system blocks

**NEW in v4.13.0 - Revenue Recognition:**
- Payment Confirmed (bank-verified) state
- Revenue Recognized (distinct from paid) state
- Revenue lifecycle tracking (order → delivery → payment → confirmed → recognized)
- Configurable recognition rules and triggers
- Deferred revenue tracking
- Return window management
- Auto-recognition based on rules

**Revenue Recognition Endpoints:**
- GET /revenue/orders - Order revenue status list
- GET /revenue/orders/{id} - Single order revenue status
- PUT /revenue/orders/{id}/stage - Update order stage
- GET /revenue/lifecycle - Lifecycle summary
- POST /revenue/confirmations - Confirm payment (bank-verified)
- POST /revenue/confirmations/bulk-from-bank - Bulk confirm from bank statement
- GET /revenue/unconfirmed - Unconfirmed payments
- POST /revenue/recognize - Recognize revenue
- POST /revenue/recognitions/{id}/reverse - Reverse recognition
- GET /revenue/unrecognized - Confirmed but unrecognized orders
- GET /revenue/deferred - Deferred revenue list
- GET /revenue/rules - Recognition rules
- GET /revenue/dashboard - Revenue recognition dashboard

**NEW in v4.12.0 - Financial Controls:**
- No backdating transactions (with approval workflow)
- Bank-verified payment matching (reconciliation)
- Variance alerts (expected vs actual)
- Locked historical periods
- Control violation logging
- Backdate request/approval workflow

**Financial Controls Endpoints:**
- GET/PUT /controls/date - Date control settings
- POST /controls/validate-date - Validate transaction date
- GET/POST /controls/backdate-requests - Backdate approval workflow
- POST /controls/backdate-requests/{id}/review - Approve/reject request
- GET /controls/periods - List locked periods
- POST /controls/periods/lock - Lock a period
- POST /controls/periods/{id}/unlock - Unlock a period
- GET/POST /bank/statements - Bank statement import
- POST /bank/statements/{id}/auto-match - Auto-match transactions
- POST /bank/transactions/{id}/match - Manual match
- GET /bank/unmatched - List unmatched transactions
- GET/POST /controls/variance-rules - Variance rule management
- POST /controls/variance-rules/check - Run variance checks
- GET /controls/alerts - List variance alerts
- POST /controls/alerts/{id}/acknowledge - Acknowledge alert
- GET /controls/violations - View control violations
- GET /controls/dashboard - Financial controls dashboard

**NEW in v4.11.0 - Inventory Financial Layer:**
- Inventory valuation (FIFO and Average cost)
- Lot/batch tracking for FIFO
- Dead stock identification with aging
- Cash locked in inventory analysis
- Inventory turnover days calculation
- Valuation comparison (FIFO vs Average)
- Automatic COGS calculation on sales

**Inventory Financial Endpoints:**
- GET/POST /inventory/items - Inventory item management
- POST /inventory/receive - Receive inventory (creates lot)
- POST /inventory/sell - Sell inventory (calculates COGS)
- POST /inventory/adjust - Inventory adjustments
- GET /inventory/valuation - Full valuation report
- GET /inventory/valuation/compare - FIFO vs Average comparison
- GET /inventory/dead-stock - Dead stock items
- GET /inventory/dead-stock/summary - Dead stock summary with aging
- GET /inventory/cash-locked - Cash locked analysis
- GET /inventory/turnover - Turnover metrics
- GET /inventory/turnover/analysis - Fast/slow moving analysis
- GET /inventory/lots - FIFO lot tracking
- GET /inventory/dashboard - Full inventory financial dashboard

**NEW in v4.10.0 - Operating Cost Tracking:**
- Fixed costs (rent, utilities, subscriptions, salaries, insurance)
- Variable costs (ads, packaging, shipping, returns, commissions)
- Department management with budgets
- Cost categories (15 classifications)
- Recurring cost automation
- Cost per order analysis by department
- Cost allocation between departments
- Budget vs actual tracking

**Operating Cost Endpoints:**
- GET/POST /departments - Department management
- GET /departments/{id}/costs - Department cost summary
- GET/POST /cost-categories - Cost categories
- GET/POST /costs - Cost entries
- GET /costs/fixed - Fixed costs only
- GET /costs/variable - Variable costs only
- GET/POST /costs/recurring - Recurring costs
- POST /costs/recurring/process - Auto-post due recurring
- GET /costs/summary - Period summary
- GET /costs/by-department - Costs by department
- GET /costs/by-category - Costs by category
- GET /costs/trend - Cost trends over time
- GET /costs/per-order - Cost per order analysis
- POST /costs/order/{id} - Record order-level costs
- POST /costs/allocations - Allocate costs to departments
- GET /costs/dashboard - Full operating cost dashboard

**NEW in v4.9.0 - Capital & Loans:**
- Capital injection tracking (cash, equipment, inventory)
- Owner/investor capital accounts
- Loan engine (received & given)
- Multiple interest calculation methods (reducing balance, flat, simple)
- Amortization schedule generation
- Principal vs interest split
- Payment tracking with allocation
- Upcoming/overdue payment alerts

**Capital & Loans Endpoints:**
- GET/POST /capital/accounts - Owner/investor accounts
- POST /capital/inject - Capital injection
- POST /capital/withdraw - Capital withdrawal (drawings)
- GET /capital/transactions - Capital transaction history
- GET /capital/summary - Total capital summary
- GET/POST /loans - Loan management
- POST /loans/calculate - Loan calculator
- GET/POST /loans/{id}/schedule - Amortization schedule
- POST /loans/{id}/activate - Activate/disburse loan
- GET/POST /loans/{id}/payments - Loan payments
- GET /loans/{id}/summary - Loan summary
- GET /capital/dashboard - Full capital & loans dashboard
- GET /loans/upcoming - Upcoming payments
- GET /loans/overdue - Overdue payments

**NEW in v4.8.0 - Taxation Module:**
- VAT tracking (output vs input with net calculation)
- PAYE calculation (Nigeria graduated rates with CRA)
- Withholding tax (10 categories, credit notes)
- Corporate Income Tax estimation (Small/Medium/Large)
- Tertiary Education Tax (TET)
- Tax reserved/paid/due tracking
- Tax lock (Profit First integration)
- Filing deadlines tracking
- Auto-reserve on transactions

**Tax Endpoints:**
- GET/POST /tax/vat - VAT summary & recording
- GET /tax/vat/transactions - VAT transactions list
- POST /tax/paye/calculate - PAYE calculator
- GET/POST /tax/paye - PAYE summary & recording
- POST /tax/paye/bulk - Bulk PAYE for all employees
- GET/POST /tax/wht - WHT summary & recording
- GET /tax/wht/rates - WHT rates by category
- POST /tax/wht/{id}/credit-note - Issue WHT credit note
- GET/POST /tax/cit/estimate - CIT estimation
- GET/POST /tax/reserves - Tax reserves (Profit First)
- POST /tax/reserves/release - Release locked reserves
- GET/POST /tax/payments - Tax payments
- GET /tax/dashboard - Full tax dashboard
- GET /tax/summary - Annual tax summary
- GET /tax/deadlines - Upcoming/overdue deadlines

**NEW in v4.7.0 - Balance Sheet:**
- Assets: Cash, Inventory, Accounts Receivable, Equipment
- Liabilities: Accounts Payable, Taxes Payable (VAT, WHT, PAYE), Loans
- Equity: Owner Capital, Retained Earnings, Current Year Net Income
- Financial ratios: Current Ratio, Quick Ratio, Debt-to-Equity, Working Capital
- Comparative balance sheet (YoY)
- Retained earnings tracking & fiscal year close
- AR Aging breakdown
- Account-to-Balance Sheet mappings

**Balance Sheet Endpoints:**
- GET /balance-sheet - Full balance sheet
- GET /balance-sheet/compare - Comparative (YoY)
- GET /balance-sheet/assets - Asset details
- GET /balance-sheet/liabilities - Liability details
- GET /balance-sheet/equity - Equity details
- GET /balance-sheet/ratios - Financial ratios with interpretations
- GET /balance-sheet/ratios/trend - Ratio trends over time
- POST /balance-sheet/snapshots - Save balance sheet
- GET /balance-sheet/retained-earnings - RE history
- POST /balance-sheet/close-year - Close fiscal year
- GET /balance-sheet/summary - Key metrics summary

**NEW in v4.6.0 - Cash Flow Statement:**
- Operating/Investing/Financing cash flow breakdown
- Cash runway tracker (days, weeks, months)
- Burn rate calculation (gross & net)
- Cash gap analysis (COD-specific: order-to-cash days)
- DA cash position tracking (unremitted collections)
- Daily cash position tracking
- Cash forecasting
- Alerts for low cash, high DA holdings

**Cash Flow Endpoints:**
- GET /cashflow/statement - Full cash flow statement
- GET /cashflow/monthly - Monthly cash flow
- GET /cashflow/quarterly - Quarterly cash flow
- GET /cashflow/runway - Runway tracker
- GET /cashflow/burn-rate - Burn rate calculation
- GET /cashflow/burn-rate/trend - 6-month burn trend
- GET /cashflow/cash-gap - Cash gap analysis
- GET /cashflow/cod-metrics - COD collection metrics
- GET /cashflow/da-cash - DA cash positions
- GET /cashflow/balance - Current cash balance
- GET /cashflow/daily-position - Daily position history
- POST /cashflow/transactions - Record cash transaction
- POST /cashflow/forecasts - Create forecast
- GET /cashflow/summary - Key metrics summary
- GET /cashflow/dashboard - Full dashboard data

**NEW in v4.5.0 - Profit & Loss Statement:**
- Full P&L generation (Revenue - COGS = Gross Profit - OpEx = Net Income)
- P&L by Product (margin per SKU)
- P&L by Channel (Facebook, Instagram, TikTok, etc.)
- P&L by Delivery Agent (contribution per DA)
- P&L by Campaign
- Monthly, Quarterly, and Yearly P&L
- Comparative P&L (YoY, MoM)
- P&L Snapshots (save and lock reports)
- 12-month trend analysis
- Account-to-P&L category mappings

**P&L Endpoints:**
- POST /pl/generate - Generate P&L for custom period
- GET /pl/monthly - Monthly P&L
- GET /pl/quarterly - Quarterly P&L
- GET /pl/yearly - Annual P&L
- GET /pl/by-product - P&L by product
- GET /pl/by-channel - P&L by sales channel
- GET /pl/by-da - P&L by delivery agent
- GET /pl/yoy - Year-over-year comparison
- GET /pl/mom - Month-over-month comparison
- GET /pl/summary - Key P&L metrics
- GET /pl/trend - 12-month trend
- GET/POST /pl/snapshots - Save P&L reports

**NEW in v4.4.0 - COGS & Product Costing:**
- Product cost structure (purchase, packaging, handling, shipping)
- Per-SKU cost tracking with history
- Gross margin per product (auto-calculated)
- Margin per sales channel (Facebook, Instagram, TikTok, etc.)
- Inventory-to-COGS auto-booking on delivery
- Supplier management
- Landed cost calculation
- Channel ROAS and contribution margin tracking

**COGS Endpoints:**
- GET/PUT /products/{id}/cost - Get/set product cost structure
- GET /products/{id}/cost/history - Cost change history
- GET /product-costs - List all product costs with margins
- POST /cogs/book/{order_id} - Book COGS for an order
- POST /cogs/return/{order_id} - Reverse COGS for return
- GET /cogs/transactions - List COGS transactions
- GET /cogs/margins/summary - Overall margin summary
- GET /cogs/margins/products - Product-level margin report
- GET /cogs/margins/channels - Channel-level margin report
- POST /cogs/channels/{channel}/ad-spend - Update channel ad spend
- GET /cogs/inventory-valuation - Get inventory valuation
- GET/POST /suppliers - Manage suppliers

**Numbering Format (v4.3.1):**
- Order Number: `{BRAND}-YYYY-####` (e.g., HIL-2026-0001, BWC-2026-0042)
- Invoice Number: `INV-YYYY-######` (e.g., INV-2026-000001)
- Credit Note: `CN-YYYY-######` (e.g., CN-2026-000001)
- Brand prefix is configurable per tenant in settings

**NEW in v4.3.0 - Invoicing System:**
- Invoice generation from orders (auto or manual)
- Sequential invoice numbering with immutability
- Credit notes / refund notes with full tracking
- Invoice-to-bank payment trail
- Nigerian VAT compliance (7.5%)
- Withholding tax support
- Customizable invoice templates
- Aging reports and payment tracking
- Invoice finalization with hash verification

**Invoicing Endpoints:**
- GET/POST /invoices - List/create invoices
- POST /invoices/from-order/{id} - Generate from order
- GET /invoices/{id} - Get invoice with items & payments
- POST /invoices/{id}/finalize - Lock invoice (immutable)
- POST /invoices/{id}/send - Mark as sent
- POST /invoices/{id}/cancel - Cancel with reason
- POST /invoices/{id}/payments - Record payment
- POST /invoice-payments/{id}/confirm - Confirm payment (bank trail)
- POST /invoices/{id}/credit-notes - Create credit note
- POST /credit-notes/{id}/issue - Issue credit note
- POST /credit-notes/{id}/apply - Apply to invoice
- GET /invoices/reports/summary - Invoice statistics
- GET /invoices/reports/aging - AR aging report

**NEW in v4.2.0 - Cash Ledger Engine (Double-Entry Accounting):**
- Complete Chart of Accounts (Nigerian SME standard)
- Double-entry journal entries (debits must equal credits)
- Bank account tracking with reconciliation
- Cash transaction ledger with running balances
- Internal transfers between accounts
- Trial Balance report
- Account statements with running balances
- Fiscal period management (open/close)
- Full audit trail for compliance

**Cash Ledger Endpoints:**
- GET/POST /ledger/accounts - Chart of accounts
- GET /ledger/accounts/{id}/balance - Account balance
- GET /ledger/accounts/{id}/statement - Account statement
- GET/POST /ledger/journal-entries - Create/list journal entries
- POST /ledger/journal-entries/{id}/post - Post draft entry
- POST /ledger/journal-entries/{id}/void - Void entry
- GET/POST /ledger/cash-transactions - Record receipts/payments
- POST /ledger/transfers - Internal bank transfers
- GET/POST /ledger/bank-accounts - Manage bank accounts
- GET /ledger/reports/trial-balance - Trial balance
- GET /ledger/reports/cash-flow - Cash flow summary
- GET/POST /ledger/fiscal-periods - Manage fiscal periods

**Account Types (Accounting Equation):**
- Assets (1000-1999) - Cash, Bank, Receivables, Inventory
- Liabilities (2000-2999) - Payables, Tax, Loans
- Equity (3000-3999) - Capital, Drawings, Retained Earnings
- Revenue (4000-4999) - Sales, Other Income
- Expenses (5000-5999) - COGS, OPEX, Marketing, Personnel

**NEW in v4.1.0 - Profit First Financial System:**
- Virtual Profit First Accounts (Income, Profit, Owner Pay, Tax, OPEX, Marketing, Growth, Inventory)
- Automatic Revenue Allocation Engine (splits payments on confirmation)
- Customizable allocation percentages per tenant
- Spend Permission System (bucket-gated spending with approval workflows)
- Zero-Temptation Controls (locked transfers between certain accounts)
- Daily/Weekly financial snapshots and summaries
- Revenue → Allocation → Spend flow reporting
- Spend limits (daily, weekly, monthly, per-transaction)
- Complete financial audit trail

**Profit First Endpoints:**
- GET/POST /profit-first/accounts - Manage virtual accounts
- GET/PUT /profit-first/allocation-rules - Configure allocation percentages
- POST /profit-first/allocate - Manual revenue allocation
- GET/POST /profit-first/spend-requests - Budget-gated spending
- POST /profit-first/transfers - Transfer between accounts (with restrictions)
- GET /profit-first/transactions - Full transaction ledger
- GET /profit-first/dashboard/daily - Daily money snapshot
- GET /profit-first/dashboard/weekly - Weekly financial summary
- GET /profit-first/reports/allocation-flow - Revenue flow visualization
- GET /profit-first/reports/spend-breakdown - Spending analysis

**v4.0.0 - API Contract Compliance:**
- Standardized API response envelope (success, data, meta, error)
- JWT Access/Refresh token architecture (15 min / 7-30 days)
- HttpOnly cookie for refresh tokens (XSS protection)
- Rate limiting on login endpoints
- Enhanced input validation with field-level errors
- Role-Based Access Control (RBAC) with permissions
- Session management with revocation support
- Improved CORS configuration

**Authentication Architecture:**
- POST /auth/login - Returns access_token + sets refresh cookie
- POST /auth/refresh - Rotates tokens with theft detection
- POST /auth/logout - Revokes sessions (single or all devices)
- GET /auth/me - Full user profile with permissions

**Standard Response Format:**
```json
{
  "success": true,
  "data": {...},
  "meta": {
    "timestamp": "2024-01-15T10:30:00Z",
    "request_id": "req_abc123",
    "version": "4.0.0",
    "pagination": {...}
  }
}
```

**Multi-Tenant Architecture:**
- Complete data isolation between tenants/businesses
- Each business gets their own workspace
- Tenant-specific branding and settings
- User management per tenant

**80+ REST API Endpoints:**
- Authentication with JWT tokens (access + refresh)
- Dashboard statistics
- Orders CRUD with status transitions
- Customers management
- Delivery Agent operations
- Telesales functions
- Inventory control
- Logistics & routing
- Accountant functions
- CEO dashboards
- HR management
- Marketing analytics
- Webhook endpoints
- Partial leads management

**32 Database Tables:**
- sf_tenants - Business/merchant accounts
- sf_tenant_users - User-tenant relationships with permissions
- **NEW: sf_sessions** - JWT session tracking
- sf_orders - Order management
- sf_customers - Customer database
- sf_products - Product catalog
- sf_packages - Product bundles
- sf_inventory - Stock management
- sf_delivery_agents - DA profiles
- sf_trips - Delivery trips
- sf_routes - Delivery routes
- sf_friday_audits - Weekly audits
- sf_discrepancies - Audit issues
- sf_remittances - Payment collection
- sf_recoveries - Debt recovery
- sf_approvals - CEO approvals
- sf_escalations - Issue escalation
- sf_productivity - Attendance tracking
- sf_leave_requests - Leave management
- sf_payroll - Salary records
- sf_campaigns - Marketing campaigns
- sf_call_logs - Telesales calls
- sf_stock_movements - Inventory history
- sf_order_history - Order status history
- sf_audit_log - System audit trail
- sf_settings - Tenant settings
- sf_notifications - User notifications
- sf_da_payments - DA payment records
- sf_webhooks - Webhook configurations
- sf_partial_leads - Partial leads from forms
- sf_webhook_logs - Request logging

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`
2. Activate through the 'Plugins' menu
3. Go to SystemForce menu to configure
4. Point your React frontend to the API

**API Base URLs:**
- Legacy: `https://yoursite.com/wp-json/systemforce/v1/`
- New: `https://yoursite.com/wp-json/erp/v1/`

**Required wp-config.php settings:**
```php
define('SF_JWT_SECRET', 'your-secure-random-key-here');
```

== Webhook Usage ==

Each tenant automatically gets a unique webhook URL:
`https://yoursite.com/wp-json/systemforce/v1/webhook/{webhook_code}`

**Setup in Form Builders:**
1. Go to your form builder's webhook settings
2. Paste your webhook URL
3. That's it! Fields are auto-mapped.

**Supported Form Builders:**
- Gravity Forms
- Elementor Forms
- WPForms
- Contact Form 7
- Ninja Forms
- Any form that supports webhooks

== Changelog ==

= 4.0.0 =
* NEW: Standardized API response format per API contract
* NEW: JWT access/refresh token architecture
* NEW: HttpOnly cookie for refresh tokens
* NEW: Rate limiting on authentication endpoints
* NEW: SF_JWT class for token management
* NEW: SF_Response class for consistent responses
* NEW: SF_Validator class for input validation
* NEW: SF_Permissions class for RBAC
* NEW: sf_sessions table for session tracking
* NEW: Token family tracking for theft detection
* NEW: Session revocation support
* IMPROVED: All order endpoints use standardized format
* IMPROVED: All customer endpoints use standardized format
* IMPROVED: Bulk operations with detailed responses
* IMPROVED: Status transition validation
* IMPROVED: Enhanced CORS configuration
* BACKWARD COMPATIBLE: Legacy endpoints still work

= 3.8.2 =
* Bug fixes and performance improvements
* Enhanced analytics dashboard

= 3.2.0 =
* NEW: Webhook system for external form integration
* NEW: Partial leads dashboard
* NEW: Auto field mapping from any form builder
* NEW: UTM parameter tracking from webhooks
* NEW: 8 new API endpoints for webhooks
* NEW: 3 new database tables
* Improved: CORS headers for X-API-Key

= 3.1.0 =
* Multi-tenant improvements
* Performance optimizations

= 3.0.0 =
* Complete multi-tenant architecture
* 27 database tables with tenant isolation
* 69 REST API endpoints
* JWT authentication with tenant switching
* Full CORS support for React frontend
* Tenant management in admin
* Role-based access control
