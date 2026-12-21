<?php
$page_title = 'Payments Tracker';
$header_title = 'Payments Tracker';
require_once 'includes/header.php';
?>

<style>
    .pt-progress { height: 6px; background: var(--border); border-radius: 99px; overflow: hidden; min-width: 90px; }
    .pt-progress > span { display: block; height: 100%; background: linear-gradient(90deg, #b8860b, #d4a24c); }
    .pt-filters { display: flex; flex-wrap: wrap; gap: 12px; padding: 16px 24px; border-bottom: 1px solid var(--border); }
    .pt-filters .form-input { width: auto; min-width: 170px; }
    .pt-user-link { cursor: pointer; color: inherit; text-decoration: none; }
    .pt-user-link:hover .fw-bold { text-decoration: underline; }
    .pt-kv { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
    .pt-kv div { background: var(--surface-alt, #f8fafc); border: 1px solid var(--border); border-radius: 10px; padding: 10px 12px; }
    .pt-kv small { display: block; color: var(--text-muted); font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; }
    .pt-section { font-size: .8rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--text-muted); margin: 22px 0 8px; }
    #ptUserModal table { font-size: .85rem; }
    .pt-neg { color: #dc2626; font-weight: 700; }
    .pt-pos { color: #16a34a; font-weight: 700; }
</style>

<div class="stats-grid" id="ptStats">
    <div class="stat-card">
        <div class="stat-icon icon-blue"><i class="bi bi-receipt"></i></div>
        <div class="stat-info"><span class="label">Registration fees paid</span><span class="value" id="stFees">–</span></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background: rgba(34,197,94,.1); color:#22c55e;"><i class="bi bi-currency-rupee"></i></div>
        <div class="stat-info"><span class="label">Fees collected</span><span class="value" id="stFeeAmt">–</span></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background: rgba(249,115,22,.1); color:#f97316;"><i class="bi bi-hourglass-split"></i></div>
        <div class="stat-info"><span class="label">Maturing in 12 months</span><span class="value" id="stSoon">–</span></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background: rgba(184,134,11,.12); color:#b8860b;"><i class="bi bi-stars"></i></div>
        <div class="stat-info"><span class="label">Bonus points credited</span><span class="value" id="stBonus">–</span></div>
    </div>
</div>

<div class="data-card">
    <div class="card-header">
        <h2>All Payments</h2>
        <div class="d-flex gap-2 align-items-center">
            <span class="small text-muted" id="ptRule"></span>
            <a href="../api/admin/payment_tracker.php?action=csv" class="btn-primary" style="text-decoration:none;">
                <i class="bi bi-download me-1"></i> Export CSV
            </a>
        </div>
    </div>

    <div class="pt-filters">
        <select id="fType" class="form-input">
            <option value="">All types</option>
            <option value="fee">Registration / Subscription fees</option>
            <option value="investment">Investments</option>
        </select>
        <select id="fStatus" class="form-input">
            <option value="">All statuses</option>
            <option value="Running">Running</option>
            <option value="Matured">Matured (bonus due)</option>
            <option value="Credited">Bonus credited</option>
        </select>
        <select id="fWithin" class="form-input">
            <option value="">Any maturity date</option>
            <option value="6">Matures within 6 months</option>
            <option value="12">Matures within 12 months</option>
            <option value="24">Matures within 24 months</option>
        </select>
        <select id="fMethod" class="form-input">
            <option value="">Any method</option>
            <option value="cashfree">Gateway</option>
            <option value="manual">Manual (UPI)</option>
            <option value="admin">Admin entry</option>
        </select>
    </div>

    <div class="table-responsive" style="padding: 8px 16px 16px;">
        <table id="ptTable" class="table align-middle" style="width:100%">
            <thead>
                <tr>
                    <th>User</th>
                    <th>Type</th>
                    <th>Amount</th>
                    <th>Method</th>
                    <th>Signed up</th>
                    <th>Paid (join date)</th>
                    <th>Age</th>
                    <th>Matures on</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <tr><td colspan="9" class="text-center text-muted py-5"><span class="spinner-border spinner-border-sm me-2"></span>Loading payments…</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Per-user view -->
<div class="modal fade" id="ptUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="ptUserTitle">User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="ptUserBody"></div>
        </div>
    </div>
</div>

<script>
(function () {
    const API = '../api/admin/payment_tracker.php';
    let rows = [];
    let maturityMonths = 100;
    let table = null;

    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const money = (v) => '₹' + Number(v || 0).toLocaleString('en-IN', {maximumFractionDigits: 2});
    const num = (v) => Number(v || 0).toLocaleString('en-IN', {maximumFractionDigits: 2});
    // Dates arrive as "YYYY-MM-DD HH:MM:SS" in IST.
    const fmtDate = (s) => {
        if (!s) return '–';
        const [d, t] = String(s).split(' ');
        const [y, m, day] = d.split('-');
        const mon = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'][parseInt(m, 10) - 1];
        return `${day} ${mon} ${y}` + (t ? ` <span class="text-muted small">${t.slice(0,5)}</span>` : '');
    };
    const methodLabel = (m) => ({cashfree: 'Gateway', manual: 'Manual (UPI)', admin: 'Admin entry'}[m] || esc(m));
    const statusBadge = (s) => {
        const cls = {Running: 'status-info', Matured: 'status-pending', Credited: 'status-resolved'}[s] || 'status-muted';
        const label = s === 'Matured' ? 'Matured – bonus due' : (s === 'Credited' ? 'Bonus credited' : s);
        return `<span class="status-badge ${cls}">${esc(label)}</span>`;
    };
    const ageCell = (r) => {
        if (r.kind !== 'fee') return `${r.months_old} mo`;
        return `<div class="small mb-1">${r.months_old} / ${maturityMonths} mo</div>
                <div class="pt-progress"><span style="width:${r.progress}%"></span></div>`;
    };

    function passesFilters(r) {
        const type = document.getElementById('fType').value;
        const status = document.getElementById('fStatus').value;
        const within = document.getElementById('fWithin').value;
        const method = document.getElementById('fMethod').value;
        if (type && r.kind !== type) return false;
        if (status && r.maturity_status !== status) return false;
        if (method && r.method !== method) return false;
        if (within && !(r.kind === 'fee' && r.maturity_status === 'Running' && r.months_left <= parseInt(within, 10))) return false;
        return true;
    }

    function render() {
        const data = rows.filter(passesFilters).map(r => [
            `<a class="pt-user-link" data-user="${r.user_id}">
                <div class="fw-bold">${r.serial_no ? r.serial_no + '. ' : ''}${esc(r.full_name)}${r.is_deleted == 1 ? ' <span class="status-badge status-danger">deleted</span>' : ''}</div>
                <div class="small text-muted">${esc(r.phone)} · ${esc(r.referral_code)}</div></a>`,
            esc(r.type) + (r.rejections > 0 ? `<div class="small text-danger">${r.rejections} rejection${r.rejections > 1 ? 's' : ''} before paying</div>` : ''),
            `<span data-order="${r.amount}">${money(r.amount)}</span>`,
            methodLabel(r.method) + (r.reference ? `<div class="small text-muted text-truncate" style="max-width:160px">${esc(r.reference)}</div>` : ''),
            `<span data-order="${esc(r.signed_up_at)}">${fmtDate(r.signed_up_at)}</span>`,
            `<span data-order="${esc(r.paid_at)}">${fmtDate(r.paid_at)}</span>`,
            `<span data-order="${r.months_old}">${ageCell(r)}</span>`,
            r.kind === 'fee'
                ? `<span data-order="${esc(r.matures_on)}">${fmtDate(r.matures_on)}<div class="small text-muted">${r.maturity_status === 'Running' ? r.months_left + ' mo left · +' + num(r.amount) + ' pts' : ''}</div></span>`
                : '<span data-order="9999">–</span>',
            r.kind === 'fee' ? statusBadge(r.maturity_status) : '<span class="status-badge status-muted">Age only</span>',
        ]);

        if (table) {
            table.clear().rows.add(data).draw();
            return;
        }
        table = $('#ptTable').DataTable({
            data,
            order: [[5, 'desc']],
            pageLength: 25,
            responsive: true,
            columnDefs: [{targets: [2, 4, 5, 6, 7], type: 'html'}],
            language: {search: 'Search name / phone / code:', emptyTable: 'No payments match these filters.'},
        });
    }

    async function load() {
        try {
            const res = await fetch(`${API}?action=list`);
            const json = await res.json();
            if (!json.success) throw new Error(json.message || 'Failed to load');
            rows = json.data;
            const s = json.summary;
            maturityMonths = s.maturity_months;
            document.getElementById('stFees').textContent = num(s.fees);
            document.getElementById('stFeeAmt').textContent = money(s.fee_amount);
            document.getElementById('stSoon').textContent = num(s.maturing_12m);
            document.getElementById('stBonus').textContent = num(s.bonus_credited_points);
            document.getElementById('ptRule').textContent =
                `Fees are credited again as Aalaya Points after ${maturityMonths} months · ${num(s.investments)} investments (${money(s.investment_amount)}) tracked for age only`;
            render();
        } catch (e) {
            document.querySelector('#ptTable tbody').innerHTML =
                `<tr><td colspan="9" class="text-center text-danger py-5">${esc(e.message)}</td></tr>`;
        }
    }

    const ledgerLabel = (t) => ({
        subscription_reward: 'Registration fee credited',
        subscription_reversal: 'Registration fee reversed',
        maturity_bonus: `${maturityMonths}-month maturity bonus`,
        maturity_bonus_reversal: 'Maturity bonus reversed',
        share_commission: 'Referral share commission',
        share_commission_reversal: 'Referral commission reversed',
        manual_credit: 'Admin credit',
        manual_debit: 'Admin debit / withdrawal',
    }[t] || esc(t));

    async function openUser(userId) {
        const body = document.getElementById('ptUserBody');
        document.getElementById('ptUserTitle').textContent = 'Loading…';
        body.innerHTML = '<div class="text-center text-muted py-5"><span class="spinner-border spinner-border-sm me-2"></span>Loading…</div>';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('ptUserModal')).show();

        try {
            const res = await fetch(`${API}?action=user&user_id=${encodeURIComponent(userId)}`);
            const d = await res.json();
            if (!d.success) throw new Error(d.message || 'Failed to load user');
            const u = d.user;
            document.getElementById('ptUserTitle').textContent = `${u.serial_no ? u.serial_no + '. ' : ''}${u.full_name || 'User'} · ID ${u.id}`;

            const payRows = d.payments.map(p => `
                <tr>
                    <td>${esc(p.type)}</td><td>${money(p.amount)}</td><td>${methodLabel(p.method)}</td>
                    <td>${fmtDate(p.paid_at)}</td><td>${ageCell(p)}</td>
                    <td>${p.kind === 'fee' ? fmtDate(p.matures_on) : '–'}</td>
                    <td>${p.kind === 'fee' ? statusBadge(p.maturity_status) : '<span class="status-badge status-muted">Age only</span>'}</td>
                    <td>${p.kind === 'fee' ? (p.maturity_credited_at ? '+' + num(p.maturity_bonus_points) + ' pts on ' + fmtDate(p.maturity_credited_at) : '+' + num(p.amount) + ' pts due') : '–'}</td>
                </tr>`).join('') || '<tr><td colspan="8" class="text-muted">No payments yet.</td></tr>';

            const invRows = d.invoices.map(i => `
                <tr>
                    <td>#${i.id}</td><td>${esc(i.description)}</td><td>${money(i.amount)}</td>
                    <td><span class="status-badge ${i.status === 'paid' ? 'status-resolved' : (i.admin_comment && i.status === 'pending' ? 'status-danger' : 'status-pending')}">${esc(i.status === 'pending' && i.admin_comment ? 'rejected – must pay again' : i.status.replace('_', ' '))}</span></td>
                    <td>${fmtDate(i.created_at)}</td><td>${fmtDate(i.paid_at)}</td>
                    <td class="small">${esc(i.manual_utr_id || i.payment_id || '')}</td>
                </tr>`).join('') || '<tr><td colspan="7" class="text-muted">No invoices.</td></tr>';

            const histRows = d.history.map(h => `
                <tr>
                    <td>${fmtDate(h.created_at)}</td><td>#${h.invoice_id}</td>
                    <td><span class="status-badge ${h.action === 'rejected' ? 'status-danger' : 'status-resolved'}">${esc(h.action.replace('_', ' '))}</span></td>
                    <td>${esc(h.old_status)} → ${esc(h.new_status)}</td><td>${esc(h.reason)}</td>
                    <td class="small">${esc(h.manual_utr_id || '')}</td><td>${esc(h.admin_user)}</td>
                </tr>`).join('') || '<tr><td colspan="7" class="text-muted">No payment events.</td></tr>';

            const ledgerRows = d.ledger.map(l => `
                <tr>
                    <td>${fmtDate(l.created_at)}</td><td>${ledgerLabel(l.transaction_type)}</td>
                    <td>${esc(l.from_user && l.from_user !== u.full_name ? l.from_user : '')}</td>
                    <td class="${Number(l.points_earned) < 0 ? 'pt-neg' : 'pt-pos'}">${Number(l.points_earned) > 0 ? '+' : ''}${num(l.points_earned)}</td>
                </tr>`).join('') || '<tr><td colspan="4" class="text-muted">No points movements.</td></tr>';

            body.innerHTML = `
                <div class="pt-kv">
                    <div><small>Phone</small>${esc(u.phone)}</div>
                    <div><small>Referral code</small>${esc(u.referral_code)}</div>
                    <div><small>Signed up</small>${fmtDate(u.signed_up_at)}</div>
                    <div><small>Joined (fee paid)</small>${u.joined_at ? fmtDate(u.joined_at) : '<span class="text-danger">Not paid</span>'}</div>
                    <div><small>Referred by</small>${esc(u.referred_by_name || '–')}${u.referred_by_code ? ' · ' + esc(u.referred_by_code) : ''}</div>
                    <div><small>Aalaya Points</small>${num(u.total_points)}</div>
                    <div><small>Shares</small>${num(u.total_shares)}</div>
                    <div><small>Investment</small>${money(u.total_investment_amount)}</div>
                    <div><small>Total paid</small>${money(d.summary.total_amount)}</div>
                    <div><small>Status</small>${u.is_deleted == 1 ? 'Deleted' : (u.is_banned == 1 ? 'Banned' : 'Active')}</div>
                </div>

                <div class="pt-section">Payments & maturity</div>
                <div class="table-responsive"><table class="table table-sm align-middle">
                    <thead><tr><th>Type</th><th>Amount</th><th>Method</th><th>Paid</th><th>Age</th><th>Matures on</th><th>Status</th><th>Bonus</th></tr></thead>
                    <tbody>${payRows}</tbody></table></div>

                <div class="pt-section">Invoices</div>
                <div class="table-responsive"><table class="table table-sm align-middle">
                    <thead><tr><th>Invoice</th><th>For</th><th>Amount</th><th>Status</th><th>Raised</th><th>Paid</th><th>UTR / Order</th></tr></thead>
                    <tbody>${invRows}</tbody></table></div>

                <div class="pt-section">Payment history (submitted, rejected, approved)</div>
                <div class="table-responsive"><table class="table table-sm align-middle">
                    <thead><tr><th>When</th><th>Invoice</th><th>Action</th><th>Status</th><th>Reason</th><th>UTR</th><th>By</th></tr></thead>
                    <tbody>${histRows}</tbody></table></div>

                <div class="pt-section">Aalaya Points ledger
                    <span class="ms-2 status-badge ${d.ledger_matches ? 'status-resolved' : 'status-danger'}">
                        ${d.ledger_matches ? 'Balance matches ledger' : 'Ledger ' + num(d.ledger_total) + ' ≠ balance ' + num(u.total_points)}
                    </span></div>
                <div class="table-responsive"><table class="table table-sm align-middle">
                    <thead><tr><th>When</th><th>Movement</th><th>From</th><th>Points</th></tr></thead>
                    <tbody>${ledgerRows}</tbody></table></div>`;
        } catch (e) {
            body.innerHTML = `<div class="text-danger py-4">${esc(e.message)}</div>`;
        }
    }

    ['fType', 'fStatus', 'fWithin', 'fMethod'].forEach(id => document.getElementById(id).addEventListener('change', render));
    document.getElementById('ptTable').addEventListener('click', (e) => {
        const link = e.target.closest('[data-user]');
        if (link) openUser(link.dataset.user);
    });

    // Deep link from Users Management: payment_tracker.php?user=ID
    const params = new URLSearchParams(location.search);
    load().then(() => { if (params.get('user')) openUser(params.get('user')); });
})();
</script>

<?php require_once 'includes/footer.php'; ?>
