<?php
// Profile Bottom Payroll Sections (Section A: Employee Info, Section B: Incentives & Allowances, Section C: Salary Calculation)
// Strictly visible ONLY to Main Admin and Finance roles.
require_once __DIR__ . '/payroll.php';

$payrollTargetUid = (int)($userRow['user_id'] ?? $actualLoggedInUserId);
$payrollTimezone = new DateTimeZone('Asia/Kolkata');
$payrollNow = new DateTimeImmutable('now', $payrollTimezone);
$payrollInitYear = (int)$payrollNow->format('Y');
$payrollInitMonth = (int)$payrollNow->format('n');

$payrollInitialData = payroll_calculate_month(
    $db,
    $payrollTargetUid,
    $payrollInitYear,
    $payrollInitMonth,
    is_array($userRow) ? $userRow : []
);
$empInfo = $payrollInitialData['employee_info'];
$empDocuments = payroll_get_documents($db, $payrollTargetUid);
$empDocTypes = payroll_document_types();
?>

<style>
    .payroll-dotted-divider {
        border: 0;
        border-top: 2px dashed #cbd5e1;
        margin: 26px 16px;
        height: 0;
        background: transparent;
    }
    .payroll-section-card {
        margin: 0 16px 6px 16px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
        overflow: hidden;
    }
    .payroll-section-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        padding: 13px 18px;
        background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
        color: #ffffff;
    }
    .payroll-section-header.theme-b {
        background: linear-gradient(135deg, #064e3b 0%, #047857 100%);
    }
    .payroll-section-header.theme-c {
        background: linear-gradient(135deg, #1e293b 0%, #0369a1 100%);
    }
    .payroll-section-title {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 14px;
        font-weight: 700;
        margin: 0;
    }
    .payroll-section-badge {
        display: inline-flex;
        align-items: center;
        padding: 3px 9px;
        border-radius: 999px;
        font-size: 10.5px;
        font-weight: 700;
        letter-spacing: 0.04em;
        background: rgba(255, 255, 255, 0.18);
        color: #ffffff;
    }
    .payroll-section-body {
        padding: 18px;
    }
    .payroll-form-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
        gap: 14px;
    }
    .payroll-field label {
        display: block;
        font-size: 11.5px;
        font-weight: 700;
        color: #475569;
        margin-bottom: 5px;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }
    .payroll-field .form-control {
        height: 36px;
        font-size: 13px;
        border-radius: 7px;
        border: 1px solid #cbd5e1;
        box-shadow: none;
    }
    .payroll-field.is-highlight .form-control {
        border-color: #2563eb;
        background: #eff6ff;
        font-weight: 700;
        color: #1e3a8a;
    }
    .payroll-actions-bar {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 10px;
        margin-top: 16px;
        padding-top: 14px;
        border-top: 1px solid #f1f5f9;
        flex-wrap: wrap;
    }
    .payroll-month-nav {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .payroll-month-btn {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 5px 11px;
        border-radius: 7px;
        border: 1px solid rgba(255, 255, 255, 0.35);
        background: rgba(255, 255, 255, 0.14);
        color: #ffffff;
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
        transition: background 0.15s ease;
    }
    .payroll-month-btn:hover {
        background: rgba(255, 255, 255, 0.26);
        color: #ffffff;
    }
    .payroll-subblock {
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        margin-bottom: 18px;
        overflow: hidden;
    }
    .payroll-subblock-hdr {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 10px 14px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
    }
    .payroll-subblock-hdr h4 {
        margin: 0;
        font-size: 13.5px;
        font-weight: 700;
        color: #0f172a;
    }
    .payroll-comp-table {
        width: 100%;
        margin: 0;
        font-size: 13px;
    }
    .payroll-comp-table th {
        background: #f1f5f9;
        color: #334155;
        font-size: 11.5px;
        font-weight: 700;
        text-transform: uppercase;
        padding: 9px 10px !important;
        border-bottom: 1px solid #cbd5e1 !important;
    }
    .payroll-comp-table td {
        padding: 8px 10px !important;
        vertical-align: middle !important;
    }
    .payroll-comp-table tfoot td {
        background: #f8fafc;
        font-weight: 700;
        color: #0f172a;
        border-top: 2px solid #cbd5e1 !important;
    }
    .payroll-kpi-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(155px, 1fr));
        gap: 12px;
        margin-bottom: 18px;
    }
    .payroll-kpi-box {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 12px 14px;
    }
    .payroll-kpi-box.is-net {
        background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
        border-color: #6ee7b7;
    }
    .payroll-kpi-box.is-penalty {
        background: #fef2f2;
        border-color: #fecaca;
    }
    .payroll-kpi-lbl {
        font-size: 11px;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        margin-bottom: 4px;
    }
    .payroll-kpi-val {
        font-size: 17px;
        font-weight: 800;
        color: #0f172a;
    }
    .payroll-kpi-box.is-net .payroll-kpi-val {
        color: #065f46;
    }
    .payroll-kpi-box.is-penalty .payroll-kpi-val {
        color: #b91c1c;
    }
    .payroll-kpi-sub {
        font-size: 11px;
        color: #64748b;
        margin-top: 2px;
    }
    .payroll-summary-split {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: 16px;
        margin-bottom: 18px;
    }
    .payroll-summary-box {
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 14px 16px;
        background: #ffffff;
    }
    .payroll-summary-box h5 {
        margin: 0 0 10px;
        font-size: 13px;
        font-weight: 700;
        color: #0f172a;
        padding-bottom: 8px;
        border-bottom: 1px solid #f1f5f9;
    }
    .payroll-line-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 5px 0;
        font-size: 12.5px;
        color: #334155;
        gap: 8px;
    }
    .payroll-line-item.is-total {
        border-top: 1.5px solid #cbd5e1;
        margin-top: 6px;
        padding-top: 8px;
        font-weight: 800;
        font-size: 13.5px;
        color: #0f172a;
    }
    .payroll-status-pill {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
    }
    .payroll-pill-present { background: #dcfce7; color: #166534; }
    .payroll-pill-late { background: #fef3c7; color: #92400e; }
    .payroll-pill-halfday { background: #ffedd5; color: #9a3412; }
    .payroll-pill-incomplete { background: #fee2e2; color: #991b1b; }
    .payroll-pill-absent, .payroll-pill-leave { background: #f1f5f9; color: #475569; }
    .payroll-pill-holiday { background: #dbeafe; color: #1e40af; }
    .payroll-pill-weekoff { background: #f8fafc; color: #94a3b8; }
    .payroll-toast-floating {
        position: fixed;
        bottom: 24px;
        right: 24px;
        z-index: 10550;
        display: none;
        align-items: center;
        gap: 9px;
        min-width: 220px;
        max-width: 360px;
        padding: 11px 16px;
        border-radius: 10px;
        font-size: 13px;
        font-weight: 600;
        color: #ffffff;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.24);
        pointer-events: none;
    }
    .payroll-toast-floating.is-saving { background: #1e293b; }
    .payroll-toast-floating.is-ok { background: #059669; }
    .payroll-toast-floating.is-err { background: #dc2626; }
    .payroll-autosave-hint {
        font-size: 11.5px;
        font-weight: 600;
        color: #64748b;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .payroll-emp-group {
        margin-top: 22px;
    }
    .payroll-emp-group:first-child {
        margin-top: 0;
    }
    .payroll-emp-group-hdr {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        flex-wrap: wrap;
        font-size: 12px;
        font-weight: 800;
        color: #1e3a8a;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding-bottom: 7px;
        margin-bottom: 13px;
        border-bottom: 1.5px solid #e2e8f0;
    }
    .payroll-emp-group-hdr i {
        color: #2563eb;
    }
    .payroll-field .form-control[readonly] {
        background: #f1f5f9;
        color: #475569;
        cursor: not-allowed;
    }
    @media (min-width: 768px) {
        .payroll-field.is-span-2 {
            grid-column: span 2;
        }
    }
    .payroll-address-split {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
        gap: 16px;
    }
    .payroll-address-card {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 14px;
    }
    .payroll-address-card-hdr {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
        margin-bottom: 12px;
        padding-bottom: 8px;
        border-bottom: 1px solid #e2e8f0;
    }
    .payroll-address-card-title {
        font-size: 12px;
        font-weight: 700;
        color: #0f172a;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }
    .payroll-same-addr-label {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin: 0;
        font-size: 12px;
        font-weight: 600;
        color: #1e3a8a;
        cursor: pointer;
        user-select: none;
    }
    .payroll-same-addr-label input[type="checkbox"] {
        margin: 0;
        width: 15px;
        height: 15px;
        cursor: pointer;
    }
    .payroll-address-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 11px;
    }
    .payroll-address-grid .is-full {
        grid-column: 1 / -1;
    }
    .payroll-docs-section {
        margin-top: 18px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        overflow: hidden;
        background: #ffffff;
    }
    .payroll-docs-hdr {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        padding: 11px 15px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
    }
    .payroll-docs-hdr h4 {
        margin: 0;
        font-size: 13px;
        font-weight: 700;
        color: #0f172a;
        display: inline-flex;
        align-items: center;
        gap: 7px;
    }
    .payroll-docs-body {
        padding: 14px;
    }
    .payroll-doc-pending-list {
        display: flex;
        flex-direction: column;
        gap: 10px;
        margin-bottom: 14px;
    }
    .payroll-doc-pending-row {
        display: grid;
        grid-template-columns: minmax(170px, 1.1fr) minmax(170px, 1.2fr) minmax(210px, 1.5fr) auto;
        gap: 10px;
        align-items: end;
        background: #eff6ff;
        border: 1px dashed #93c5fd;
        border-radius: 8px;
        padding: 11px 12px;
    }
    @media (max-width: 900px) {
        .payroll-doc-pending-row {
            grid-template-columns: 1fr;
            align-items: stretch;
        }
    }
    .payroll-doc-pending-row .payroll-field label {
        margin-bottom: 4px;
    }
    .payroll-doc-type-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 9px;
        border-radius: 999px;
        font-size: 11.5px;
        font-weight: 700;
        background: #eff6ff;
        color: #1e40af;
        border: 1px solid #bfdbfe;
        white-space: nowrap;
    }
    .payroll-doc-type-badge.is-other {
        background: #f5f3ff;
        color: #5b21b6;
        border-color: #ddd6fe;
    }
    .payroll-docs-empty {
        text-align: center;
        padding: 16px 12px;
        font-size: 12.5px;
        color: #64748b;
        background: #f8fafc;
        border: 1px dashed #cbd5e1;
        border-radius: 8px;
    }
</style>

<div id="payrollFloatingToast" class="payroll-toast-floating" role="status" aria-live="polite"></div>

<!-- Dotted Separation Line before Section A -->
<hr class="payroll-dotted-divider" />

<!-- SECTION A: EMPLOYEE INFORMATION FORM -->
<div class="payroll-section-card" id="payrollSectionA">
    <div class="payroll-section-header">
        <div class="payroll-section-title">
            <span class="payroll-section-badge">SECTION A</span>
            <i class="fa fa-user-circle" aria-hidden="true"></i>
            <span>Employee Information Form</span>
        </div>
        <span style="font-size: 11.5px; opacity: 0.9;">Visible only to Main Admin &amp; Finance</span>
    </div>
    <div class="payroll-section-body">
        <form id="payrollEmployeeInfoForm">
            <!-- 1. Basic & Employment Details -->
            <div class="payroll-emp-group">
                <div class="payroll-emp-group-hdr">
                    <span><i class="fa fa-id-badge"></i> Basic &amp; Employment Details</span>
                </div>
                <div class="payroll-form-grid">
                    <div class="payroll-field">
                        <label for="payrollFullName">Full Name</label>
                        <input type="text" class="form-control" id="payrollFullName" name="full_name"
                               value="<?php echo htmlspecialchars($empInfo['full_name'], ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="e.g. Rajesh Kumar Sharma">
                    </div>
                    <div class="payroll-field is-highlight">
                        <label for="payrollBasicSalary">Monthly Basic Salary (₹) *</label>
                        <input type="number" step="0.01" min="0" class="form-control" id="payrollBasicSalary" name="monthly_basic_salary"
                               value="<?php echo htmlspecialchars((string)$empInfo['monthly_basic_salary'], ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="e.g. 35000" required>
                    </div>
                    <div class="payroll-field">
                        <label for="payrollEmpCode">Employee ID / Code</label>
                        <input type="text" class="form-control" id="payrollEmpCode" name="employee_code"
                               value="<?php echo htmlspecialchars($empInfo['employee_code'], ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="e.g. EMP-001">
                    </div>
                    <div class="payroll-field">
                        <label for="payrollDesignation">Designation</label>
                        <input type="text" class="form-control" id="payrollDesignation" name="designation"
                               value="<?php echo htmlspecialchars($empInfo['designation'], ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="e.g. Lead Consultant">
                    </div>
                    <div class="payroll-field">
                        <label for="payrollDepartment">Department</label>
                        <input type="text" class="form-control" id="payrollDepartment" name="department"
                               value="<?php echo htmlspecialchars($empInfo['department'], ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="e.g. Consulting / Audit">
                    </div>
                    <div class="payroll-field">
                        <label for="payrollJoiningDate">Date of Joining</label>
                        <input type="date" class="form-control" id="payrollJoiningDate" name="joining_date"
                               value="<?php echo htmlspecialchars($empInfo['joining_date'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="payroll-field">
                        <label for="payrollPaymentMode">Payment Mode</label>
                        <select class="form-control" id="payrollPaymentMode" name="payment_mode">
                            <?php foreach (['Bank Transfer', 'Cheque', 'Cash', 'UPI'] as $pm): ?>
                                <option value="<?php echo $pm; ?>" <?php echo ($empInfo['payment_mode'] === $pm) ? 'selected' : ''; ?>><?php echo $pm; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <!-- 2. Contact Details -->
            <div class="payroll-emp-group">
                <div class="payroll-emp-group-hdr">
                    <span><i class="fa fa-phone-square"></i> Contact Details</span>
                </div>
                <div class="payroll-form-grid">
                    <div class="payroll-field">
                        <label for="payrollMobileNo">Mobile</label>
                        <input type="text" class="form-control" id="payrollMobileNo" name="mobile_no"
                               value="<?php echo htmlspecialchars($empInfo['mobile_no'], ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="e.g. +91 9876543210">
                    </div>
                    <div class="payroll-field">
                        <label for="payrollAltContact">Alternate Contact</label>
                        <input type="text" class="form-control" id="payrollAltContact" name="alternate_contact"
                               value="<?php echo htmlspecialchars($empInfo['alternate_contact'], ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="e.g. +91 9823012345">
                    </div>
                    <div class="payroll-field is-span-2">
                        <label for="payrollEmailAddresses">Email Addresses</label>
                        <input type="text" class="form-control" id="payrollEmailAddresses" name="email_addresses"
                               value="<?php echo htmlspecialchars($empInfo['email_addresses'], ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="e.g. work@aitf.co.in, personal@gmail.com">
                    </div>
                </div>
            </div>

            <!-- 3. Residence Addresses -->
            <div class="payroll-emp-group">
                <div class="payroll-emp-group-hdr">
                    <span><i class="fa fa-map-marker"></i> Address Details</span>
                </div>
                <div class="payroll-address-split">
                    <!-- Current Residence / Correspondence Address -->
                    <div class="payroll-address-card" id="payrollCurrentAddressFields">
                        <div class="payroll-address-card-hdr">
                            <span class="payroll-address-card-title">Current Residence / Correspondence Address</span>
                        </div>
                        <div class="payroll-address-grid">
                            <div class="payroll-field is-full">
                                <label for="payrollCurrStreet">Street</label>
                                <input type="text" class="form-control curr-addr-input" data-addr-key="street" id="payrollCurrStreet" name="current_street"
                                       value="<?php echo htmlspecialchars($empInfo['current_street'], ENT_QUOTES, 'UTF-8'); ?>"
                                       placeholder="House / Flat No., Building, Street / Locality">
                            </div>
                            <div class="payroll-field">
                                <label for="payrollCurrCity">City</label>
                                <input type="text" class="form-control curr-addr-input" data-addr-key="city" id="payrollCurrCity" name="current_city"
                                       value="<?php echo htmlspecialchars($empInfo['current_city'], ENT_QUOTES, 'UTF-8'); ?>"
                                       placeholder="e.g. Pune">
                            </div>
                            <div class="payroll-field">
                                <label for="payrollCurrState">State</label>
                                <input type="text" class="form-control curr-addr-input" data-addr-key="state" id="payrollCurrState" name="current_state"
                                       value="<?php echo htmlspecialchars($empInfo['current_state'], ENT_QUOTES, 'UTF-8'); ?>"
                                       placeholder="e.g. Maharashtra">
                            </div>
                            <div class="payroll-field">
                                <label for="payrollCurrPincode">PIN Code</label>
                                <input type="text" class="form-control curr-addr-input" data-addr-key="pincode" id="payrollCurrPincode" name="current_pincode"
                                       value="<?php echo htmlspecialchars($empInfo['current_pincode'], ENT_QUOTES, 'UTF-8'); ?>"
                                       placeholder="e.g. 411001">
                            </div>
                            <div class="payroll-field">
                                <label for="payrollCurrCountry">Country</label>
                                <input type="text" class="form-control curr-addr-input" data-addr-key="country" id="payrollCurrCountry" name="current_country"
                                       value="<?php echo htmlspecialchars($empInfo['current_country'], ENT_QUOTES, 'UTF-8'); ?>"
                                       placeholder="e.g. India">
                            </div>
                        </div>
                    </div>

                    <!-- Permanent Residence Address / Address as per Aadhaar / Passport -->
                    <?php $sameAddrChecked = !empty($empInfo['same_as_current_address']); ?>
                    <div class="payroll-address-card" id="payrollPermanentAddressFields">
                        <div class="payroll-address-card-hdr">
                            <span class="payroll-address-card-title">Permanent Residence Address / Address as per Aadhaar / Passport</span>
                            <label class="payroll-same-addr-label" for="payrollSameAsCurrent">
                                <input type="hidden" name="same_as_current_address" value="0">
                                <input type="checkbox" id="payrollSameAsCurrent" name="same_as_current_address" value="1" <?php echo $sameAddrChecked ? 'checked' : ''; ?>>
                                <span>Same as current Address</span>
                            </label>
                        </div>
                        <div class="payroll-address-grid">
                            <div class="payroll-field is-full">
                                <label for="payrollPermStreet">Street</label>
                                <input type="text" class="form-control perm-addr-input" data-addr-key="street" id="payrollPermStreet" name="permanent_street"
                                       value="<?php echo htmlspecialchars($empInfo['permanent_street'], ENT_QUOTES, 'UTF-8'); ?>"
                                       placeholder="House / Flat No., Building, Street / Locality" <?php echo $sameAddrChecked ? 'readonly' : ''; ?>>
                            </div>
                            <div class="payroll-field">
                                <label for="payrollPermCity">City</label>
                                <input type="text" class="form-control perm-addr-input" data-addr-key="city" id="payrollPermCity" name="permanent_city"
                                       value="<?php echo htmlspecialchars($empInfo['permanent_city'], ENT_QUOTES, 'UTF-8'); ?>"
                                       placeholder="e.g. Pune" <?php echo $sameAddrChecked ? 'readonly' : ''; ?>>
                            </div>
                            <div class="payroll-field">
                                <label for="payrollPermState">State</label>
                                <input type="text" class="form-control perm-addr-input" data-addr-key="state" id="payrollPermState" name="permanent_state"
                                       value="<?php echo htmlspecialchars($empInfo['permanent_state'], ENT_QUOTES, 'UTF-8'); ?>"
                                       placeholder="e.g. Maharashtra" <?php echo $sameAddrChecked ? 'readonly' : ''; ?>>
                            </div>
                            <div class="payroll-field">
                                <label for="payrollPermPincode">PIN Code</label>
                                <input type="text" class="form-control perm-addr-input" data-addr-key="pincode" id="payrollPermPincode" name="permanent_pincode"
                                       value="<?php echo htmlspecialchars($empInfo['permanent_pincode'], ENT_QUOTES, 'UTF-8'); ?>"
                                       placeholder="e.g. 411001" <?php echo $sameAddrChecked ? 'readonly' : ''; ?>>
                            </div>
                            <div class="payroll-field">
                                <label for="payrollPermCountry">Country</label>
                                <input type="text" class="form-control perm-addr-input" data-addr-key="country" id="payrollPermCountry" name="permanent_country"
                                       value="<?php echo htmlspecialchars($empInfo['permanent_country'], ENT_QUOTES, 'UTF-8'); ?>"
                                       placeholder="e.g. India" <?php echo $sameAddrChecked ? 'readonly' : ''; ?>>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 4. Personal Information -->
            <div class="payroll-emp-group">
                <div class="payroll-emp-group-hdr">
                    <span><i class="fa fa-user"></i> Personal Information</span>
                </div>
                <div class="payroll-form-grid">
                    <div class="payroll-field">
                        <label for="payrollDob">Date of Birth</label>
                        <input type="date" class="form-control" id="payrollDob" name="date_of_birth"
                               value="<?php echo htmlspecialchars($empInfo['date_of_birth'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="payroll-field">
                        <label for="payrollPan">PAN No</label>
                        <input type="text" class="form-control" id="payrollPan" name="pan_no"
                               value="<?php echo htmlspecialchars($empInfo['pan_no'], ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="e.g. ABCDE1234F">
                    </div>
                    <div class="payroll-field">
                        <label for="payrollUanPf">UAN / PF No.</label>
                        <input type="text" class="form-control" id="payrollUanPf" name="uan_pf_no"
                               value="<?php echo htmlspecialchars($empInfo['uan_pf_no'], ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="e.g. 100123456789">
                    </div>
                    <div class="payroll-field">
                        <label for="payrollBloodGroup">Blood Group</label>
                        <select class="form-control" id="payrollBloodGroup" name="blood_group">
                            <option value="">Select Blood Group</option>
                            <?php
                            $bloodGroups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
                            $currBg = $empInfo['blood_group'];
                            if ($currBg !== '' && !in_array($currBg, $bloodGroups, true)) {
                                $bloodGroups[] = $currBg;
                            }
                            foreach ($bloodGroups as $bg): ?>
                                <option value="<?php echo htmlspecialchars($bg, ENT_QUOTES, 'UTF-8'); ?>" <?php echo ($currBg === $bg) ? 'selected' : ''; ?>><?php echo htmlspecialchars($bg, ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="payroll-field is-span-2">
                        <label for="payrollEmergencyContact">Emergency Contact Number, Name and Relationship</label>
                        <input type="text" class="form-control" id="payrollEmergencyContact" name="emergency_contact"
                               value="<?php echo htmlspecialchars($empInfo['emergency_contact'], ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="e.g. 9876543210 - Sunita Sharma (Mother)">
                    </div>
                    <div class="payroll-field is-span-2">
                        <label for="payrollMedicalConditions">Any medical conditions that may require workplace support</label>
                        <input type="text" class="form-control" id="payrollMedicalConditions" name="medical_conditions"
                               value="<?php echo htmlspecialchars($empInfo['medical_conditions'], ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="Specify any medical conditions or 'None'">
                    </div>
                </div>
            </div>

            <!-- 5. Bank Details -->
            <div class="payroll-emp-group">
                <div class="payroll-emp-group-hdr">
                    <span><i class="fa fa-university"></i> Bank Details</span>
                </div>
                <div class="payroll-form-grid">
                    <div class="payroll-field">
                        <label for="payrollAccountHolder">Account Holder Name</label>
                        <input type="text" class="form-control" id="payrollAccountHolder" name="bank_account_holder"
                               value="<?php echo htmlspecialchars($empInfo['bank_account_holder'], ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="Name as per bank passbook">
                    </div>
                    <div class="payroll-field">
                        <label for="payrollBankName">Bank Name and Branch</label>
                        <input type="text" class="form-control" id="payrollBankName" name="bank_name"
                               value="<?php echo htmlspecialchars($empInfo['bank_name'], ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="e.g. HDFC Bank, MG Road Branch">
                    </div>
                    <div class="payroll-field">
                        <label for="payrollAccountNo">Account No</label>
                        <input type="text" class="form-control" id="payrollAccountNo" name="bank_account_no"
                               value="<?php echo htmlspecialchars($empInfo['bank_account_no'], ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="Account Number">
                    </div>
                    <div class="payroll-field">
                        <label for="payrollIfsc">IFSC Code</label>
                        <input type="text" class="form-control" id="payrollIfsc" name="bank_ifsc"
                               value="<?php echo htmlspecialchars($empInfo['bank_ifsc'], ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="e.g. HDFC0001234">
                    </div>
                    <div class="payroll-field">
                        <label for="payrollAccountType">Account Type</label>
                        <select class="form-control" id="payrollAccountType" name="bank_account_type">
                            <option value="">Select Account Type</option>
                            <?php
                            $accTypes = ['Savings', 'Current', 'Salary', 'NRE / NRO'];
                            $currAccType = $empInfo['bank_account_type'];
                            if ($currAccType !== '' && !in_array($currAccType, $accTypes, true)) {
                                $accTypes[] = $currAccType;
                            }
                            foreach ($accTypes as $at): ?>
                                <option value="<?php echo htmlspecialchars($at, ENT_QUOTES, 'UTF-8'); ?>" <?php echo ($currAccType === $at) ? 'selected' : ''; ?>><?php echo htmlspecialchars($at, ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <div class="payroll-actions-bar" style="justify-content: space-between;">
                <span class="payroll-autosave-hint"><i class="fa fa-bolt text-primary"></i> Auto-saves automatically as you type or change any field</span>
                <span id="payrollInfoSaveStatus" class="payroll-autosave-hint"></span>
            </div>
        </form>

        <!-- 6. Document Attachments -->
        <div class="payroll-docs-section" id="payrollEmpDocsSection">
            <div class="payroll-docs-hdr">
                <h4>
                    <i class="fa fa-paperclip text-primary"></i>
                    <span>Document Attachments</span>
                    <span class="payroll-doc-type-badge" id="payrollDocsCountBadge"><?php echo count($empDocuments); ?></span>
                </h4>
                <button type="button" class="btn btn-xs btn-primary" id="btnAddEmpDocAttachment" style="font-weight: 600; padding: 5px 12px; border-radius: 6px;">
                    <i class="fa fa-plus"></i> Add Document Attachment
                </button>
            </div>
            <div class="payroll-docs-body">
                <div id="payrollDocPendingList" class="payroll-doc-pending-list" style="display: none;"></div>
                <div id="payrollDocSavedList"></div>
            </div>
        </div>
    </div>
</div>

<!-- Dotted Separation Line between Section A and Section B -->
<hr class="payroll-dotted-divider" />

<!-- SECTION B: SALARY AND INCENTIVE CALCULATION (MONTH-WISE) -->
<div class="payroll-section-card" id="payrollSectionB">
    <div class="payroll-section-header theme-b">
        <div class="payroll-section-title">
            <span class="payroll-section-badge">SECTION B</span>
            <i class="fa fa-calculator" aria-hidden="true"></i>
            <span id="payrollMonthHeading">Salary and Incentive Calculation for <?php echo htmlspecialchars($payrollInitialData['month_label'], ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
        <div class="payroll-month-nav">
            <button type="button" class="payroll-month-btn" id="btnPayrollPrevMonth" title="Load previous month">
                <i class="fa fa-chevron-left"></i> Past Month
            </button>
            <button type="button" class="payroll-month-btn" id="btnPayrollNextMonth" title="Load next month">
                Next Month <i class="fa fa-chevron-right"></i>
            </button>
        </div>
    </div>
    <div class="payroll-section-body">
        <!-- B.1 Incentives -->
        <div class="payroll-subblock">
            <div class="payroll-subblock-hdr">
                <h4><i class="fa fa-star text-warning"></i> Incentives</h4>
                <button type="button" class="btn btn-xs btn-success" id="btnAddIncentiveRow" style="font-weight: 600; padding: 4px 10px;">
                    <i class="fa fa-plus"></i> Add Incentive
                </button>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered payroll-comp-table" id="payrollIncentivesTable">
                    <thead>
                        <tr>
                            <th style="width: 44%;">Type of Incentive</th>
                            <th style="width: 16%;">Multi factor</th>
                            <th style="width: 18%;">Amount (₹)</th>
                            <th style="width: 16%; text-align: right;">Total (₹)</th>
                            <th style="width: 6%; text-align: center;">Del</th>
                        </tr>
                    </thead>
                    <tbody id="payrollIncentivesBody"></tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3" class="text-right">Total Incentives</td>
                            <td class="text-right" id="payrollIncentivesTotalCell">₹0.00</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- B.3 Allowances -->
        <div class="payroll-subblock">
            <div class="payroll-subblock-hdr">
                <h4><i class="fa fa-road text-primary"></i> B.3 Allowances</h4>
                <button type="button" class="btn btn-xs btn-primary" id="btnAddAllowanceRow" style="font-weight: 600; padding: 4px 10px;">
                    <i class="fa fa-plus"></i> Add Allowance
                </button>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered payroll-comp-table" id="payrollAllowancesTable">
                    <thead>
                        <tr>
                            <th style="width: 44%;">Type of Allowances</th>
                            <th style="width: 16%;">Multi factor</th>
                            <th style="width: 18%;">Amount (₹)</th>
                            <th style="width: 16%; text-align: right;">Total (₹)</th>
                            <th style="width: 6%; text-align: center;">Del</th>
                        </tr>
                    </thead>
                    <tbody id="payrollAllowancesBody"></tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3" class="text-right">Total Allowances</td>
                            <td class="text-right" id="payrollAllowancesTotalCell">₹0.00</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="payroll-actions-bar" style="justify-content: space-between;">
            <span class="payroll-autosave-hint"><i class="fa fa-bolt text-success"></i> Auto-saves automatically as you type (Incentive-only or Allowance-only supported)</span>
            <span id="payrollComponentsSaveStatus" class="payroll-autosave-hint"></span>
        </div>
    </div>
</div>

<!-- Dotted Separation Line before Final Salary Section -->
<hr class="payroll-dotted-divider" />

<!-- FINAL SECTION: SALARY DISPLAY & ATTENDANCE-BASED DAILY CALCULATION -->
<div class="payroll-section-card" id="payrollSectionSalary">
    <div class="payroll-section-header theme-c">
        <div class="payroll-section-title">
            <span class="payroll-section-badge">SALARY</span>
            <i class="fa fa-inr" aria-hidden="true"></i>
            <span id="payrollSalaryHeading">Salary Summary for <?php echo htmlspecialchars($payrollInitialData['month_label'], ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
        <span id="payrollCutoffNote" style="font-size: 11.5px; opacity: 0.92;"></span>
    </div>
    <div class="payroll-section-body">
        <div id="payrollIncompleteAlert" style="display: none; margin-bottom: 16px; padding: 12px 14px; border-radius: 9px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b;"></div>

        <div class="payroll-kpi-grid" id="payrollKpiGrid"></div>

        <div class="payroll-summary-split">
            <div class="payroll-summary-box" id="payrollEarningsBreakdownBox"></div>
            <div class="payroll-summary-box" id="payrollPenaltyBreakdownBox"></div>
        </div>

        <div class="payroll-subblock" style="margin-bottom: 0;">
            <div class="payroll-subblock-hdr" style="cursor: pointer;" id="payrollDailyToggleHdr">
                <h4><i class="fa fa-calendar"></i> Daily Attendance &amp; Running Salary Log <small id="payrollDailyCountLabel" style="color: #64748b; font-weight: 600;"></small></h4>
                <button type="button" class="btn btn-xs btn-default" id="btnToggleDailyLog"><i class="fa fa-chevron-up"></i></button>
            </div>
            <div class="table-responsive" id="payrollDailyTableWrap">
                <table class="table table-bordered table-hover payroll-comp-table" id="payrollDailyBreakdownTable">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Day</th>
                            <th>In Time</th>
                            <th>Out Time</th>
                            <th>Status</th>
                            <th class="text-center">Paid Day</th>
                            <th class="text-right">Basic Earned</th>
                            <th class="text-right">Late Penalty</th>
                            <th>Rule / Action</th>
                        </tr>
                    </thead>
                    <tbody id="payrollDailyBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var payrollState = {
        targetUserId: <?php echo (int)$payrollTargetUid; ?>,
        year: <?php echo (int)$payrollInitYear; ?>,
        month: <?php echo (int)$payrollInitMonth; ?>,
        data: <?php echo json_encode($payrollInitialData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
        documents: <?php echo json_encode($empDocuments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>
    };

    function escHtml(v) {
        return $('<div>').text(v == null ? '' : String(v)).html();
    }

    function fmtMoney(num) {
        var n = parseFloat(num || 0);
        if (isNaN(n)) n = 0;
        return '₹' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    var payrollToastTimer = null;
    function showFloatingToast(msg, stateType) {
        var $t = $('#payrollFloatingToast');
        var icon = stateType === 'err' ? 'fa-exclamation-circle' : (stateType === 'saving' ? 'fa-spinner fa-spin' : 'fa-check-circle');
        $t.removeClass('is-ok is-err is-saving')
          .addClass(stateType === 'err' ? 'is-err' : (stateType === 'saving' ? 'is-saving' : 'is-ok'))
          .html('<i class="fa ' + icon + '" aria-hidden="true"></i> <span>' + escHtml(msg) + '</span>')
          .stop(true, true)
          .fadeIn(140);
        clearTimeout(payrollToastTimer);
        if (stateType !== 'saving') {
            payrollToastTimer = setTimeout(function () {
                $t.fadeOut(220);
            }, 2600);
        }
    }

    function createComponentRowHtml(type, item) {
        var title = item && item.title ? item.title : '';
        var factor = (item && item.multi_factor !== undefined) ? item.multi_factor : '1';
        var amount = (item && item.amount !== undefined) ? item.amount : '0';
        var placeholder = type === 'incentive' ? 'e.g. ISO Consulting Projects' : 'e.g. Travelling Bike Petrol charges / Km';
        return '<tr class="payroll-comp-row" data-type="' + type + '">' +
            '<td><input type="text" class="form-control input-sm comp-title" value="' + escHtml(title) + '" placeholder="' + placeholder + '"></td>' +
            '<td><input type="number" step="0.01" min="0" class="form-control input-sm comp-factor" value="' + escHtml(factor) + '"></td>' +
            '<td><input type="number" step="0.01" min="0" class="form-control input-sm comp-amount" value="' + escHtml(amount) + '"></td>' +
            '<td class="text-right comp-row-total" style="font-weight:700;">₹0.00</td>' +
            '<td class="text-center"><button type="button" class="btn btn-xs btn-danger btn-remove-comp-row" title="Remove"><i class="fa fa-trash"></i></button></td>' +
        '</tr>';
    }

    function recalcComponentTables() {
        var incTotal = 0;
        $('#payrollIncentivesBody tr.payroll-comp-row').each(function () {
            var f = parseFloat($(this).find('.comp-factor').val()) || 0;
            var a = parseFloat($(this).find('.comp-amount').val()) || 0;
            var t = Math.max(0, f) * Math.max(0, a);
            incTotal += t;
            $(this).find('.comp-row-total').text(fmtMoney(t));
        });
        $('#payrollIncentivesTotalCell').text(fmtMoney(incTotal));

        var allTotal = 0;
        $('#payrollAllowancesBody tr.payroll-comp-row').each(function () {
            var f = parseFloat($(this).find('.comp-factor').val()) || 0;
            var a = parseFloat($(this).find('.comp-amount').val()) || 0;
            var t = Math.max(0, f) * Math.max(0, a);
            allTotal += t;
            $(this).find('.comp-row-total').text(fmtMoney(t));
        });
        $('#payrollAllowancesTotalCell').text(fmtMoney(allTotal));
    }

    function renderComponents(components) {
        var incList = (components && components.incentives) ? components.incentives : [];
        var allList = (components && components.allowances) ? components.allowances : [];

        var $incBody = $('#payrollIncentivesBody').empty();
        if (incList.length) {
            incList.forEach(function (it) { $incBody.append(createComponentRowHtml('incentive', it)); });
        } else {
            $incBody.append(createComponentRowHtml('incentive', { title: '', multi_factor: 1, amount: 0 }));
        }

        var $allBody = $('#payrollAllowancesBody').empty();
        if (allList.length) {
            allList.forEach(function (it) { $allBody.append(createComponentRowHtml('allowance', it)); });
        } else {
            $allBody.append(createComponentRowHtml('allowance', { title: '', multi_factor: 1, amount: 0 }));
        }
        recalcComponentTables();
    }

    function collectComponentRows(tbodySelector) {
        var rows = [];
        var missingTitle = false;
        $(tbodySelector + ' tr.payroll-comp-row').each(function () {
            var title = $.trim($(this).find('.comp-title').val() || '');
            var factor = parseFloat($(this).find('.comp-factor').val());
            if (isNaN(factor) || factor < 0) factor = 0;
            var amount = parseFloat($(this).find('.comp-amount').val());
            if (isNaN(amount) || amount < 0) amount = 0;
            if (title === '' && amount === 0) return;
            if (title === '' && amount > 0) {
                missingTitle = true;
                return;
            }
            rows.push({ title: title, multi_factor: factor, amount: amount });
        });
        return { rows: rows, missingTitle: missingTitle };
    }

    function renderSalarySection(p) {
        if (!p) return;
        payrollState.year = p.year;
        payrollState.month = p.month;
        payrollState.data = p;

        $('#payrollMonthHeading').text('Salary and Incentive Calculation for ' + p.month_label);
        $('#payrollSalaryHeading').text('Salary Summary for ' + p.month_label);

        var cutoffTxt = p.cutoff_day > 0
            ? ('Calculated up to Day ' + p.cutoff_day + ' of ' + p.days_in_month + (p.is_current_month ? ' (Running Daily)' : ' (Completed Month)'))
            : 'Upcoming month (0 days elapsed)';
        $('#payrollCutoffNote').text(cutoffTxt);

        var s = p.summary || {};
        var incDays = p.incomplete_days || [];
        if (incDays.length > 0) {
            var incHtml = '<div style="font-weight:700; margin-bottom:6px;"><i class="fa fa-exclamation-triangle"></i> ' +
                incDays.length + ' Incomplete Punch-Out Day(s) Pending Action (₹0 paid until marked Present or Absent):</div>' +
                '<div style="display:flex; flex-wrap:wrap; gap:8px;">';
            incDays.forEach(function (d) {
                incHtml += '<div style="background:#fff; border:1px solid #fca5a5; border-radius:6px; padding:5px 9px; font-size:12px; display:inline-flex; align-items:center; gap:6px;">' +
                    '<strong>' + escHtml(d.date) + '</strong> (' + escHtml(d.in_time_fmt) + ')' +
                    '<button type="button" class="btn btn-xs btn-success btn-resolve-incomplete" data-date="' + escHtml(d.date) + '" data-status="present">Present</button>' +
                    '<button type="button" class="btn btn-xs btn-danger btn-resolve-incomplete" data-date="' + escHtml(d.date) + '" data-status="absent">Absent</button>' +
                '</div>';
            });
            incHtml += '</div>';
            $('#payrollIncompleteAlert').html(incHtml).show();
        } else {
            $('#payrollIncompleteAlert').hide().empty();
        }

        // KPI Grid
        var kpiHtml = '' +
            '<div class="payroll-kpi-box">' +
                '<div class="payroll-kpi-lbl">Monthly Basic</div>' +
                '<div class="payroll-kpi-val">' + fmtMoney(s.monthly_basic_salary) + '</div>' +
                '<div class="payroll-kpi-sub">Per Day (÷ 26): ' + fmtMoney(s.per_day_salary) + '</div>' +
            '</div>' +
            '<div class="payroll-kpi-box">' +
                '<div class="payroll-kpi-lbl">Payable Days</div>' +
                '<div class="payroll-kpi-val">' + escHtml(s.payable_days) + ' / 26</div>' +
                '<div class="payroll-kpi-sub">Present: ' + escHtml(s.present_days) + ' | Half: ' + escHtml(s.half_days) + ' | Holiday: ' + escHtml(s.holiday_days) + ' | Leave/Abs: ' + escHtml(s.unpaid_leave_days) + '</div>' +
            '</div>' +
            '<div class="payroll-kpi-box">' +
                '<div class="payroll-kpi-lbl">Earned Basic</div>' +
                '<div class="payroll-kpi-val">' + fmtMoney(s.earned_basic) + '</div>' +
                '<div class="payroll-kpi-sub">' + escHtml(s.payable_days) + ' × ' + fmtMoney(s.per_day_salary) + '</div>' +
            '</div>' +
            '<div class="payroll-kpi-box">' +
                '<div class="payroll-kpi-lbl">Incentives + Allowances</div>' +
                '<div class="payroll-kpi-val" style="color:#0369a1;">' + fmtMoney((s.total_incentives || 0) + (s.total_allowances || 0)) + '</div>' +
                '<div class="payroll-kpi-sub">Inc: ' + fmtMoney(s.total_incentives) + ' | Allow: ' + fmtMoney(s.total_allowances) + '</div>' +
            '</div>' +
            '<div class="payroll-kpi-box is-penalty">' +
                '<div class="payroll-kpi-lbl">Late Mark Penalty</div>' +
                '<div class="payroll-kpi-val">- ' + fmtMoney(s.total_late_penalty) + '</div>' +
                '<div class="payroll-kpi-sub">9:45-10:30 Lates: ' + escHtml(s.grace_late_count) + '/4' + (s.grace_threshold_exceeded ? ' (5+ Triggered!)' : '') + '</div>' +
            '</div>' +
            '<div class="payroll-kpi-box is-net">' +
                '<div class="payroll-kpi-lbl">Net Payable Salary</div>' +
                '<div class="payroll-kpi-val">' + fmtMoney(s.net_payable_salary) + '</div>' +
                '<div class="payroll-kpi-sub">For ' + escHtml(p.month_label) + '</div>' +
            '</div>';
        $('#payrollKpiGrid').html(kpiHtml);

        // Earnings Breakdown Box
        var comp = p.components || { incentives: [], allowances: [] };
        var earnHtml = '<h5><i class="fa fa-plus-circle text-success"></i> Earnings Breakdown</h5>' +
            '<div class="payroll-line-item"><span>Earned Basic Salary (' + escHtml(s.payable_days) + ' days × ' + fmtMoney(s.per_day_salary) + ')</span><strong>' + fmtMoney(s.earned_basic) + '</strong></div>';
        (comp.incentives || []).forEach(function (it) {
            earnHtml += '<div class="payroll-line-item"><span>Incentive: ' + escHtml(it.title) + ' (' + escHtml(it.multi_factor) + ' × ' + fmtMoney(it.amount) + ')</span><strong>' + fmtMoney(it.total_amount) + '</strong></div>';
        });
        (comp.allowances || []).forEach(function (it) {
            earnHtml += '<div class="payroll-line-item"><span>Allowance: ' + escHtml(it.title) + ' (' + escHtml(it.multi_factor) + ' × ' + fmtMoney(it.amount) + ')</span><strong>' + fmtMoney(it.total_amount) + '</strong></div>';
        });
        earnHtml += '<div class="payroll-line-item is-total"><span>Gross Earnings</span><span>' + fmtMoney(s.gross_earnings) + '</span></div>';
        $('#payrollEarningsBreakdownBox').html(earnHtml);

        // Penalties & Deductions Box
        var penHtml = '<h5><i class="fa fa-minus-circle text-danger"></i> Late Marks &amp; Deductions</h5>' +
            '<div class="payroll-line-item"><span>9:45 AM – 10:30 AM Late Count</span><strong>' + escHtml(s.grace_late_count) + (s.grace_threshold_exceeded ? ' (5+ Rule: All Penalized)' : ' (Within 4 Free Limit)') + '</strong></div>' +
            '<div class="payroll-line-item"><span>10:30 AM – 11:00 AM Late Days (₹500 each)</span><strong>' + escHtml(s.immediate_500_count) + '</strong></div>' +
            '<div class="payroll-line-item"><span>After 11:00 AM / Half Days (0.5 day cut)</span><strong>' + escHtml(s.half_days) + '</strong></div>' +
            '<div class="payroll-line-item"><span>Leave / Absent / Incomplete Days (1 day cut)</span><strong>' + escHtml((s.leave_days || 0) + (s.absent_days || 0) + (s.incomplete_days || 0)) + '</strong></div>' +
            '<div class="payroll-line-item is-total" style="color:#b91c1c;"><span>Total Late-Mark Penalty Deducted</span><span>- ' + fmtMoney(s.total_late_penalty) + '</span></div>' +
            '<div class="payroll-line-item is-total" style="color:#065f46; border-top: 2px solid #10b981;"><span>Final Net Payable Salary</span><span>' + fmtMoney(s.net_payable_salary) + '</span></div>';
        $('#payrollPenaltyBreakdownBox').html(penHtml);

        // Daily Log Table
        var daily = p.daily_breakdown || [];
        $('#payrollDailyCountLabel').text('(' + daily.length + ' day' + (daily.length === 1 ? '' : 's') + ')');
        var $dailyBody = $('#payrollDailyBody').empty();
        if (!daily.length) {
            $dailyBody.append('<tr><td colspan="9" class="text-center text-muted">No elapsed days in ' + escHtml(p.month_label) + '.</td></tr>');
        } else {
            daily.forEach(function (d) {
                var pillClass = 'payroll-pill-' + (d.status || 'absent');
                var actionBtns = '';
                if (d.can_override) {
                    actionBtns = '<div style="margin-top:4px; display:flex; gap:4px; flex-wrap:wrap;">' +
                        (d.override_status !== 'present' ? '<button type="button" class="btn btn-xs btn-success btn-resolve-incomplete" data-date="' + escHtml(d.date) + '" data-status="present">Mark Present</button>' : '') +
                        (d.override_status !== 'absent' ? '<button type="button" class="btn btn-xs btn-danger btn-resolve-incomplete" data-date="' + escHtml(d.date) + '" data-status="absent">Mark Absent</button>' : '') +
                        (d.override_status ? '<button type="button" class="btn btn-xs btn-default btn-resolve-incomplete" data-date="' + escHtml(d.date) + '" data-status="clear">Reset</button>' : '') +
                    '</div>';
                }
                $dailyBody.append('<tr>' +
                    '<td><strong>' + escHtml(d.date) + '</strong></td>' +
                    '<td>' + escHtml(d.day_name) + '</td>' +
                    '<td>' + escHtml(d.in_time_fmt) + '</td>' +
                    '<td>' + escHtml(d.out_time_fmt) + '</td>' +
                    '<td><span class="payroll-status-pill ' + pillClass + '">' + escHtml(d.label) + '</span></td>' +
                    '<td class="text-center">' + escHtml(d.paid_factor) + '</td>' +
                    '<td class="text-right">' + fmtMoney(d.day_basic_earned) + '</td>' +
                    '<td class="text-right" style="' + (d.imposed_penalty > 0 ? 'color:#b91c1c; font-weight:700;' : 'color:#64748b;') + '">' + (d.imposed_penalty > 0 ? '- ' + fmtMoney(d.imposed_penalty) : '₹0.00') + '</td>' +
                    '<td style="font-size:12px;">' + escHtml(d.rule_note) + actionBtns + '</td>' +
                '</tr>');
            });
        }
    }

    function loadPayrollMonth(year, month) {
        $.ajax({
            url: 'payroll_action.php',
            type: 'GET',
            dataType: 'json',
            data: {
                action: 'load_month',
                target_user_id: payrollState.targetUserId,
                year: year,
                month: month
            },
            success: function (res) {
                if (res && res.success && res.payroll) {
                    renderComponents(res.payroll.components);
                    renderSalarySection(res.payroll);
                } else {
                    alert((res && res.error) || 'Failed to load payroll month.');
                }
            },
            error: function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.error) || 'Error loading month data.';
                alert(msg);
            }
        });
    }

    function fmtFileSize(bytes) {
        var b = parseInt(bytes || 0, 10);
        if (isNaN(b) || b <= 0) return '0 B';
        if (b < 1024) return b + ' B';
        if (b < 1024 * 1024) return (b / 1024).toFixed(1) + ' KB';
        return (b / (1024 * 1024)).toFixed(2) + ' MB';
    }

    function renderEmployeeDocuments(docs) {
        payrollState.documents = Array.isArray(docs) ? docs : [];
        var list = payrollState.documents;
        $('#payrollDocsCountBadge').text(list.length);
        var $wrap = $('#payrollDocSavedList').empty();

        if (!list.length) {
            $wrap.html('<div class="payroll-docs-empty"><i class="fa fa-folder-open-o"></i> No documents attached yet. Click <strong>+ Add Document Attachment</strong> above to attach Aadhaar Card, PAN Card, Bank Account, Basic Document, or Other documents.</div>');
            return;
        }

        var html = '<div class="table-responsive"><table class="table table-bordered table-hover payroll-comp-table" style="margin:0;">' +
            '<thead><tr>' +
                '<th style="width:45px; text-align:center;">#</th>' +
                '<th style="width:24%;">Document Type</th>' +
                '<th>Attached File</th>' +
                '<th style="width:110px;">Size</th>' +
                '<th style="width:155px;">Uploaded On</th>' +
                '<th style="width:130px; text-align:center;">Action</th>' +
            '</tr></thead><tbody>';

        list.forEach(function (doc, idx) {
            var isOther = doc.document_type === 'other';
            var badgeLabel = isOther ? ('Other: ' + doc.document_label) : doc.document_label;
            var viewUrl = 'payroll_action.php?action=view_document&target_user_id=' + encodeURIComponent(payrollState.targetUserId) + '&document_id=' + encodeURIComponent(doc.id);
            var dlUrl = viewUrl + '&download=1';
            html += '<tr>' +
                '<td class="text-center">' + (idx + 1) + '</td>' +
                '<td><span class="payroll-doc-type-badge ' + (isOther ? 'is-other' : '') + '"><i class="fa fa-file-text-o"></i> ' + escHtml(badgeLabel) + '</span></td>' +
                '<td><a href="' + viewUrl + '" target="_blank" style="font-weight:600; color:#1d4ed8;">' + escHtml(doc.original_name) + '</a></td>' +
                '<td style="color:#64748b; font-size:12px;">' + escHtml(fmtFileSize(doc.file_size)) + '</td>' +
                '<td style="color:#64748b; font-size:12px;">' + escHtml(doc.uploaded_at || '') + '</td>' +
                '<td class="text-center" style="white-space:nowrap;">' +
                    '<a href="' + viewUrl + '" target="_blank" class="btn btn-xs btn-default" title="View Document"><i class="fa fa-eye"></i></a> ' +
                    '<a href="' + dlUrl + '" class="btn btn-xs btn-info" title="Download Document"><i class="fa fa-download"></i></a> ' +
                    '<button type="button" class="btn btn-xs btn-danger btn-delete-emp-doc" data-doc-id="' + escHtml(doc.id) + '" title="Delete Document"><i class="fa fa-trash"></i></button>' +
                '</td>' +
            '</tr>';
        });

        html += '</tbody></table></div>';
        $wrap.html(html);
    }

    function createPendingDocRowHtml() {
        return '<div class="payroll-doc-pending-row">' +
            '<div class="payroll-field">' +
                '<label>Document Type *</label>' +
                '<select class="form-control emp-doc-type-select">' +
                    '<option value="aadhaar_card">Aadhaar Card</option>' +
                    '<option value="pan_card">PAN Card</option>' +
                    '<option value="bank_account">Bank Account</option>' +
                    '<option value="basic_document">Basic Document</option>' +
                    '<option value="other">Other</option>' +
                '</select>' +
            '</div>' +
            '<div class="payroll-field emp-doc-custom-wrap" style="display:none;">' +
                '<label>Document Name *</label>' +
                '<input type="text" class="form-control emp-doc-custom-name" placeholder="Enter document name...">' +
            '</div>' +
            '<div class="payroll-field emp-doc-file-wrap">' +
                '<label>Choose File *</label>' +
                '<input type="file" class="form-control emp-doc-file-input" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.txt" style="padding:5px 8px;">' +
            '</div>' +
            '<div style="display:flex; gap:6px; align-items:center;">' +
                '<button type="button" class="btn btn-sm btn-success btn-upload-emp-doc" style="height:36px; font-weight:600; border-radius:7px;"><i class="fa fa-upload"></i> Upload</button>' +
                '<button type="button" class="btn btn-sm btn-default btn-remove-pending-doc" title="Cancel" style="height:36px; border-radius:7px;"><i class="fa fa-times"></i></button>' +
            '</div>' +
        '</div>';
    }

    $(document).ready(function () {
        renderComponents(payrollState.data.components);
        renderSalarySection(payrollState.data);
        renderEmployeeDocuments(payrollState.documents);

        $('#btnAddIncentiveRow').on('click', function () {
            $('#payrollIncentivesBody').append(createComponentRowHtml('incentive', { title: '', multi_factor: 1, amount: 0 }));
            recalcComponentTables();
        });

        $('#btnAddAllowanceRow').on('click', function () {
            $('#payrollAllowancesBody').append(createComponentRowHtml('allowance', { title: '', multi_factor: 1, amount: 0 }));
            recalcComponentTables();
        });

        var empInfoTimer = null;
        var compSaveTimer = null;
        var empInfoSeq = 0;
        var compSaveSeq = 0;

        function saveEmployeeInfoAuto() {
            var seq = ++empInfoSeq;
            var payload = $('#payrollEmployeeInfoForm').serializeArray();
            payload.push({ name: 'action', value: 'save_employee_info' });
            payload.push({ name: 'target_user_id', value: payrollState.targetUserId });
            payload.push({ name: 'year', value: payrollState.year });
            payload.push({ name: 'month', value: payrollState.month });

            $('#payrollInfoSaveStatus').html('<i class="fa fa-spinner fa-spin"></i> Saving...');
            showFloatingToast('Saving Employee Info...', 'saving');
            $.ajax({
                url: 'payroll_action.php',
                type: 'POST',
                dataType: 'json',
                data: payload,
                success: function (res) {
                    if (seq !== empInfoSeq) return;
                    if (res && res.success) {
                        $('#payrollInfoSaveStatus').html('<i class="fa fa-check-circle text-success"></i> Saved');
                        showFloatingToast('Employee info saved & salary updated', 'ok');
                        if (res.payroll) renderSalarySection(res.payroll);
                    } else {
                        var err = (res && res.error) || 'Save failed.';
                        $('#payrollInfoSaveStatus').html('<i class="fa fa-exclamation-triangle text-danger"></i> ' + escHtml(err));
                        showFloatingToast(err, 'err');
                    }
                },
                error: function (xhr) {
                    if (seq !== empInfoSeq) return;
                    var msg = (xhr.responseJSON && xhr.responseJSON.error) || 'Error saving employee info.';
                    $('#payrollInfoSaveStatus').html('<i class="fa fa-exclamation-triangle text-danger"></i> ' + escHtml(msg));
                    showFloatingToast(msg, 'err');
                }
            });
        }

        function saveComponentsAuto(allowTitleWarning) {
            var incRes = collectComponentRows('#payrollIncentivesBody');
            var allRes = collectComponentRows('#payrollAllowancesBody');
            if ((incRes.missingTitle || allRes.missingTitle) && allowTitleWarning) {
                showFloatingToast('Enter Type name to include row with amount', 'err');
            }

            var seq = ++compSaveSeq;
            $('#payrollComponentsSaveStatus').html('<i class="fa fa-spinner fa-spin"></i> Saving...');
            showFloatingToast('Saving for ' + (payrollState.data.month_label || '') + '...', 'saving');

            $.ajax({
                url: 'payroll_action.php',
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'save_components',
                    target_user_id: payrollState.targetUserId,
                    year: payrollState.year,
                    month: payrollState.month,
                    incentives_json: JSON.stringify(incRes.rows),
                    allowances_json: JSON.stringify(allRes.rows)
                },
                success: function (res) {
                    if (seq !== compSaveSeq) return;
                    if (res && res.success) {
                        $('#payrollComponentsSaveStatus').html('<i class="fa fa-check-circle text-success"></i> Saved');
                        showFloatingToast('Saved & salary recalculated', 'ok');
                        if (res.payroll) {
                            renderSalarySection(res.payroll);
                        }
                    } else {
                        var err = (res && res.error) || 'Save failed.';
                        $('#payrollComponentsSaveStatus').html('<i class="fa fa-exclamation-triangle text-danger"></i> ' + escHtml(err));
                        showFloatingToast(err, 'err');
                    }
                },
                error: function (xhr) {
                    if (seq !== compSaveSeq) return;
                    var msg = (xhr.responseJSON && xhr.responseJSON.error) || 'Error saving components.';
                    $('#payrollComponentsSaveStatus').html('<i class="fa fa-exclamation-triangle text-danger"></i> ' + escHtml(msg));
                    showFloatingToast(msg, 'err');
                }
            });
        }

        $(document).on('click', '.btn-remove-comp-row', function () {
            var $tbody = $(this).closest('tbody');
            $(this).closest('tr').remove();
            if ($tbody.children('tr.payroll-comp-row').length === 0) {
                var type = $tbody.attr('id') === 'payrollAllowancesBody' ? 'allowance' : 'incentive';
                $tbody.append(createComponentRowHtml(type, { title: '', multi_factor: 1, amount: 0 }));
            }
            recalcComponentTables();
            clearTimeout(compSaveTimer);
            saveComponentsAuto(false);
        });

        $(document).on('input', '#payrollIncentivesBody .comp-title, #payrollIncentivesBody .comp-factor, #payrollIncentivesBody .comp-amount, #payrollAllowancesBody .comp-title, #payrollAllowancesBody .comp-factor, #payrollAllowancesBody .comp-amount', function () {
            recalcComponentTables();
            clearTimeout(compSaveTimer);
            compSaveTimer = setTimeout(function () {
                saveComponentsAuto(false);
            }, 600);
        });

        $(document).on('change', '#payrollIncentivesBody .comp-title, #payrollIncentivesBody .comp-factor, #payrollIncentivesBody .comp-amount, #payrollAllowancesBody .comp-title, #payrollAllowancesBody .comp-factor, #payrollAllowancesBody .comp-amount', function () {
            recalcComponentTables();
            clearTimeout(compSaveTimer);
            saveComponentsAuto(true);
        });

        $('#btnPayrollPrevMonth').on('click', function () {
            clearTimeout(compSaveTimer);
            var y = payrollState.year;
            var m = payrollState.month - 1;
            if (m < 1) { m = 12; y -= 1; }
            loadPayrollMonth(y, m);
        });

        $('#btnPayrollNextMonth').on('click', function () {
            clearTimeout(compSaveTimer);
            var y = payrollState.year;
            var m = payrollState.month + 1;
            if (m > 12) { m = 1; y += 1; }
            loadPayrollMonth(y, m);
        });

        function syncPermanentAddressFromCurrent() {
            var isSame = $('#payrollSameAsCurrent').is(':checked');
            $('#payrollPermanentAddressFields .perm-addr-input').each(function () {
                var key = $(this).attr('data-addr-key');
                if (isSame) {
                    var currVal = $('#payrollCurrentAddressFields .curr-addr-input[data-addr-key="' + key + '"]').val() || '';
                    $(this).val(currVal).prop('readonly', true);
                } else {
                    $(this).prop('readonly', false);
                }
            });
        }

        $('#payrollSameAsCurrent').on('change', function () {
            syncPermanentAddressFromCurrent();
        });

        $('#payrollCurrentAddressFields').on('input', '.curr-addr-input', function () {
            if ($('#payrollSameAsCurrent').is(':checked')) {
                var key = $(this).attr('data-addr-key');
                $('#payrollPermanentAddressFields .perm-addr-input[data-addr-key="' + key + '"]').val($(this).val());
            }
        });

        $('#payrollEmployeeInfoForm').on('submit', function (e) {
            e.preventDefault();
            clearTimeout(empInfoTimer);
            saveEmployeeInfoAuto();
        });

        $('#payrollEmployeeInfoForm').on('input', 'input, textarea', function () {
            clearTimeout(empInfoTimer);
            empInfoTimer = setTimeout(saveEmployeeInfoAuto, 600);
        });

        $('#payrollEmployeeInfoForm').on('change', 'input, select, textarea', function () {
            clearTimeout(empInfoTimer);
            saveEmployeeInfoAuto();
        });

        $('#btnAddEmpDocAttachment').on('click', function () {
            var $list = $('#payrollDocPendingList');
            $list.show().append(createPendingDocRowHtml());
        });

        $(document).on('change', '.emp-doc-type-select', function () {
            var $row = $(this).closest('.payroll-doc-pending-row');
            var val = $(this).val();
            if (val === 'other') {
                $row.find('.emp-doc-custom-wrap').show();
                $row.find('.emp-doc-custom-name').focus();
            } else {
                $row.find('.emp-doc-custom-wrap').hide();
                $row.find('.emp-doc-custom-name').val('');
            }
        });

        $(document).on('click', '.btn-remove-pending-doc', function () {
            $(this).closest('.payroll-doc-pending-row').remove();
            if ($('#payrollDocPendingList .payroll-doc-pending-row').length === 0) {
                $('#payrollDocPendingList').hide();
            }
        });

        $(document).on('click', '.btn-upload-emp-doc', function () {
            var $btn = $(this);
            var $row = $btn.closest('.payroll-doc-pending-row');
            var docType = $row.find('.emp-doc-type-select').val();
            var customName = $.trim($row.find('.emp-doc-custom-name').val() || '');
            var fileInput = $row.find('.emp-doc-file-input')[0];

            if (docType === 'other' && customName === '') {
                showFloatingToast('Please enter the document name for Other.', 'err');
                $row.find('.emp-doc-custom-name').focus();
                return;
            }
            if (!fileInput || !fileInput.files || !fileInput.files.length) {
                showFloatingToast('Please select a file to attach.', 'err');
                return;
            }

            var fd = new FormData();
            fd.append('action', 'upload_document');
            fd.append('target_user_id', payrollState.targetUserId);
            fd.append('document_type', docType);
            fd.append('custom_name', customName);
            fd.append('document_file', fileInput.files[0]);

            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Uploading...');
            showFloatingToast('Uploading document...', 'saving');

            $.ajax({
                url: 'payroll_action.php',
                type: 'POST',
                dataType: 'json',
                data: fd,
                processData: false,
                contentType: false,
                success: function (res) {
                    if (res && res.success) {
                        $row.remove();
                        if ($('#payrollDocPendingList .payroll-doc-pending-row').length === 0) {
                            $('#payrollDocPendingList').hide();
                        }
                        renderEmployeeDocuments(res.documents || []);
                        showFloatingToast('Document attached successfully', 'ok');
                    } else {
                        $btn.prop('disabled', false).html('<i class="fa fa-upload"></i> Upload');
                        showFloatingToast((res && res.error) || 'Failed to upload document.', 'err');
                    }
                },
                error: function (xhr) {
                    $btn.prop('disabled', false).html('<i class="fa fa-upload"></i> Upload');
                    var msg = (xhr.responseJSON && xhr.responseJSON.error) || 'Error uploading document.';
                    showFloatingToast(msg, 'err');
                }
            });
        });

        $(document).on('click', '.btn-delete-emp-doc', function () {
            var $btn = $(this);
            var docId = $btn.attr('data-doc-id');
            if (!docId || !confirm('Remove this attached document?')) return;

            $btn.prop('disabled', true);
            showFloatingToast('Deleting document...', 'saving');
            $.ajax({
                url: 'payroll_action.php',
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'delete_document',
                    target_user_id: payrollState.targetUserId,
                    document_id: docId
                },
                success: function (res) {
                    if (res && res.success) {
                        renderEmployeeDocuments(res.documents || []);
                        showFloatingToast('Document removed', 'ok');
                    } else {
                        $btn.prop('disabled', false);
                        showFloatingToast((res && res.error) || 'Failed to delete document.', 'err');
                    }
                },
                error: function (xhr) {
                    $btn.prop('disabled', false);
                    var msg = (xhr.responseJSON && xhr.responseJSON.error) || 'Error deleting document.';
                    showFloatingToast(msg, 'err');
                }
            });
        });

        $(document).on('click', '.btn-resolve-incomplete', function () {
            var $btn = $(this);
            var dateStr = $btn.attr('data-date');
            var status = $btn.attr('data-status');
            $btn.prop('disabled', true);
            showFloatingToast('Updating attendance status...', 'saving');
            $.ajax({
                url: 'payroll_action.php',
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'resolve_incomplete',
                    target_user_id: payrollState.targetUserId,
                    year: payrollState.year,
                    month: payrollState.month,
                    attendance_date: dateStr,
                    override_status: status
                },
                success: function (res) {
                    if (res && res.success && res.payroll) {
                        renderSalarySection(res.payroll);
                        showFloatingToast('Attendance updated & salary recalculated', 'ok');
                    } else {
                        showFloatingToast((res && res.error) || 'Failed to update attendance status.', 'err');
                    }
                },
                error: function (xhr) {
                    showFloatingToast((xhr.responseJSON && xhr.responseJSON.error) || 'Error updating attendance status.', 'err');
                }
            });
        });

        $('#payrollDailyToggleHdr').on('click', function () {
            $('#payrollDailyTableWrap').slideToggle(150);
            $('#btnToggleDailyLog i').toggleClass('fa-chevron-up fa-chevron-down');
        });
    });
})();
</script>
