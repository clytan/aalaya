<?php
$page_title = 'Investment Management';
$header_title = 'Investment Management';
require_once 'includes/header.php';
?>

<div class="data-card">
    <div class="card-header">
        <h2>User Investments</h2>
        <div class="d-flex gap-2">
            <a href="../api/admin/investments.php?action=csv" class="btn-ghost" style="text-decoration:none;">
                <i class="bi bi-download"></i> Export CSV
            </a>
            <button type="button" class="btn-primary" id="addInvestmentBtn">
                <i class="bi bi-plus-lg"></i> Add Investment
            </button>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="stats-grid mb-4">
        <div class="stat-card">
            <div class="stat-icon icon-green">
                <i class="bi bi-currency-rupee"></i>
            </div>
            <div class="stat-info">
                <span class="label">Total Investments</span>
                <span class="value" id="statTotalInvestment">₹0</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon" style="background: rgba(59, 130, 246, 0.1); color: #3b82f6;">
                <i class="bi bi-graph-up"></i>
            </div>
            <div class="stat-info">
                <span class="label">Investment Count</span>
                <span class="value" id="statInvestmentCount">0</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon" style="background: rgba(249, 105, 170, 0.1); color: #F969AA;">
                <i class="bi bi-calendar3"></i>
            </div>
            <div class="stat-info">
                <span class="label">Dated This Month</span>
                <span class="value" id="statMonth">₹0</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon" style="background: rgba(34, 197, 94, 0.1); color: #22c55e;">
                <i class="bi bi-people"></i>
            </div>
            <div class="stat-info">
                <span class="label">Active Investors</span>
                <span class="value" id="statInvestorCount">0</span>
            </div>
        </div>
    </div>
    
    <div class="d-flex gap-2 flex-wrap align-items-center" style="padding: 16px 20px 0;">
        <select id="fStatus" class="form-input" style="width:auto;" aria-label="Status">
            <option value="">All entries</option>
            <option value="Active">Active only</option>
            <option value="Reversed">Reversed / reversal entries</option>
        </select>
        <label class="small text-muted">From <input type="date" id="fFrom" class="form-input" style="width:auto; display:inline-block;"></label>
        <label class="small text-muted">To <input type="date" id="fTo" class="form-input" style="width:auto; display:inline-block;"></label>
        <button type="button" class="btn-ghost" id="fClear">Clear</button>
        <span class="small text-muted ms-auto" id="filterTotal"></span>
    </div>

    <div class="table-responsive">
        <table id="investmentsTable" class="table table-hover align-middle" style="width:100%;">
            <thead>
                <tr>
                    <th>No.</th>
                    <th>User</th>
                    <th>Amount (₹)</th>
                    <th>Date</th>
                    <th>Payment</th>
                    <th>Note</th>
                    <th>Status</th>
                    <th>Added by</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody id="investmentsTableBody">
                <tr>
                    <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 48px 0;">
                        <span class="spinner-border spinner-border-sm me-2"></span> Loading investments...
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Add / Edit Investment Modal -->
<div id="investmentModal" class="modal-overlay">
    <div class="modal-card" style="max-width: 560px;">
        <div class="modal-header">
            <h2 id="investmentModalTitle">Add Investment</h2>
            <button type="button" class="btn-icon-close" data-close-modal aria-label="Close">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <form id="investmentForm">
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="investment_id" value="">
            <div class="modal-body" style="overflow-y:auto;">

                <div class="form-group" id="userPickGroup">
                    <label class="form-label" for="userSearch">User *</label>
                    <input type="search" id="userSearch" class="form-input mb-2" placeholder="Search by name, phone or number" autocomplete="off">
                    <select id="userSelect" name="user_id" class="form-input" size="5">
                        <option value="">Loading users...</option>
                    </select>
                </div>
                <div class="form-group" id="userFixed" style="display:none;"></div>

                <div class="row">
                    <div class="form-group col-sm-6">
                        <label class="form-label" for="invAmount">Amount (₹) *</label>
                        <input type="number" id="invAmount" name="amount" class="form-input" required placeholder="e.g. 111111" min="0.01" step="0.01">
                    </div>
                    <div class="form-group col-sm-6">
                        <label class="form-label" for="invDate">Investment date *</label>
                        <input type="date" id="invDate" name="invested_on" class="form-input" required>
                    </div>
                    <div class="form-group col-sm-6">
                        <label class="form-label" for="invMode">Payment mode</label>
                        <select id="invMode" name="payment_mode" class="form-input">
                            <option value="">Not specified</option>
                            <option>Cash</option>
                            <option>Bank Transfer</option>
                            <option>UPI</option>
                            <option>Cheque</option>
                            <option>Other</option>
                        </select>
                    </div>
                    <div class="form-group col-sm-6">
                        <label class="form-label" for="invRef">Reference / UTR / cheque no.</label>
                        <input type="text" id="invRef" name="reference_no" class="form-input" maxlength="100">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="invNote">Note</label>
                    <input type="text" id="invNote" name="note" class="form-input" maxlength="255">
                </div>

                <div class="form-group" id="reasonGroup" style="display:none;">
                    <label class="form-label" for="invReason">Reason for the change (needed when amount or date changes)</label>
                    <input type="text" id="invReason" name="reason" class="form-input" maxlength="255">
                </div>

                <div id="sharePreview" class="small text-muted"></div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-ghost" data-close-modal>Cancel</button>
                <button type="submit" class="btn-primary" id="investmentSubmit">Add Investment</button>
            </div>
        </form>
    </div>
</div>

<!-- Reverse Modal -->
<div id="reverseModal" class="modal-overlay">
    <div class="modal-card" style="max-width: 480px;">
        <div class="modal-header">
            <h2>Reverse Investment</h2>
            <button type="button" class="btn-icon-close" data-close-modal aria-label="Close"><i class="bi bi-x-lg"></i></button>
        </div>
        <form id="reverseForm">
            <input type="hidden" name="action" value="reverse">
            <input type="hidden" name="investment_id" value="">
            <div class="modal-body">
                <p id="reverseText"></p>
                <p class="small text-muted">This cancels the entry: the amount, any shares it earned and the referral points paid for those shares are taken back. The original stays in the list, marked Reversed. This cannot be undone; add a new investment if needed.</p>
                <div class="form-group">
                    <label class="form-label" for="revReason">Reason *</label>
                    <input type="text" id="revReason" name="reason" class="form-input" maxlength="200" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-ghost" data-close-modal>Cancel</button>
                <button type="submit" class="btn-primary" style="background:#ef4444;">Reverse Investment</button>
            </div>
        </form>
    </div>
</div>

<!-- History Modal -->
<div id="historyModal" class="modal-overlay">
    <div class="modal-card" style="max-width: 620px;">
        <div class="modal-header">
            <h2 id="historyTitle">Change history</h2>
            <button type="button" class="btn-icon-close" data-close-modal aria-label="Close"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body" id="historyBody" style="overflow-y:auto;"></div>
    </div>
</div>

<script src="js/admin-investments.js?v=<?php echo @filemtime(__DIR__ . '/js/admin-investments.js'); ?>"></script>
<?php require_once 'includes/footer.php'; ?>
