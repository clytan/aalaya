(function () {
    const API = '../api/admin/investments.php';
    const $id = (id) => document.getElementById(id);
    let rows = [];
    let users = [];
    let threshold = 111111;
    let table = null;
    let editing = null;

    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const money = (v) => '₹' + Number(v || 0).toLocaleString('en-IN', {maximumFractionDigits: 2});
    // Dates arrive as "YYYY-MM-DD HH:MM:SS" in IST; Safari cannot parse that form.
    const fmtDate = (s) => {
        if (!s) return '–';
        const [y, m, d] = String(s).slice(0, 10).split('-');
        return `${d} ${['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'][parseInt(m, 10) - 1]} ${y}`;
    };
    const today = () => new Date().toLocaleDateString('en-CA', {timeZone: 'Asia/Kolkata'});
    const badge = (s) => `<span class="status-badge ${{Active: 'status-resolved', Reversed: 'status-danger'}[s] || 'status-muted'}">${s}</span>`;

    const show = (id) => $id(id).classList.add('active');
    const closeAll = () => document.querySelectorAll('.modal-overlay.active').forEach(m => m.classList.remove('active'));

    // ---- List -----------------------------------------------------------
    function visibleRows() {
        const status = $id('fStatus').value, from = $id('fFrom').value, to = $id('fTo').value;
        return rows.filter(r => {
            const day = r.created_at.slice(0, 10);
            if (status === 'Active' && r.status !== 'Active') return false;
            if (status === 'Reversed' && r.status === 'Active') return false;
            return (!from || day >= from) && (!to || day <= to);
        });
    }

    function render() {
        const list = visibleRows();
        const total = list.reduce((sum, r) => sum + Number(r.amount), 0);
        $id('filterTotal').textContent = `${list.length} entr${list.length === 1 ? 'y' : 'ies'} · ${money(total)}`;

        if (table) { table.destroy(); table = null; }
        $id('investmentsTableBody').innerHTML = list.map(r => {
            const actions = r.status === 'Active' ? `
                <button class="btn btn-outline-primary" data-act="edit" data-id="${r.id}" title="Edit"><i class="bi bi-pencil"></i></button>
                <button class="btn btn-outline-danger" data-act="reverse" data-id="${r.id}" title="Reverse"><i class="bi bi-arrow-counterclockwise"></i></button>` : '';
            return `
            <tr>
                <td data-order="${r.row_no}"><div class="fw-bold">${r.row_no}</div><div class="small text-muted" title="Permanent investment ID">ID ${r.id}</div></td>
                <td>
                    <div class="fw-bold">${esc(r.full_name)}</div>
                    <div class="small text-muted">${r.user_serial ? 'User ' + r.user_serial + ' · ' : ''}${esc(r.phone)}</div>
                </td>
                <td class="fw-bold ${Number(r.amount) < 0 ? 'text-danger' : ''}" data-order="${r.amount}">${money(r.amount)}</td>
                <td data-order="${esc(r.created_at)}">${fmtDate(r.created_at)}${r.updated_at ? '<div class="small text-muted">edited</div>' : ''}</td>
                <td>${esc(r.payment_mode) || '<span class="text-muted">–</span>'}${r.reference_no ? `<div class="small text-muted">${esc(r.reference_no)}</div>` : ''}</td>
                <td class="small">${esc(r.note)}</td>
                <td>${badge(r.status)}</td>
                <td class="small text-muted">${esc(r.admin_name || 'System')}</td>
                <td class="text-end">
                    <div class="btn-group btn-group-sm">${actions}
                        <button class="btn btn-outline-secondary" data-act="history" data-id="${r.id}" title="Change history"><i class="bi bi-clock-history"></i></button>
                        <a class="btn btn-outline-dark" href="print-invoice.php?type=investment&id=${r.id}" target="_blank" title="Print invoice"><i class="bi bi-printer"></i></a>
                    </div>
                </td>
            </tr>`;
        }).join('');

        table = $('#investmentsTable').DataTable({
            responsive: true,
            lengthMenu: [[10, 25, 50, -1], [10, 25, 50, 'All']],
            pageLength: 25,
            order: [[3, 'desc']],
            columnDefs: [{orderable: false, targets: [8]}],
            language: {emptyTable: 'No investments match these filters.'},
        });
    }

    async function loadInvestments() {
        try {
            const result = await (await fetch(API)).json();
            if (!result.success) throw new Error(result.message);
            rows = result.data;
            // 1, 2, 3 ... in the order they were entered, whatever the database ID.
            [...rows].sort((a, b) => a.id - b.id).forEach((r, i) => { r.row_no = i + 1; });
            threshold = Number(result.share_threshold) || threshold;
            $id('statTotalInvestment').textContent = money(result.stats.total_amount);
            $id('statInvestmentCount').textContent = result.stats.total_count;
            $id('statMonth').textContent = money(result.stats.month_amount);
            $id('statInvestorCount').textContent = result.stats.total_investors;
            render();
        } catch (e) {
            console.error(e);
            $id('investmentsTableBody').innerHTML = '<tr><td colspan="9" class="text-center text-danger py-5">Failed to load data.</td></tr>';
        }
    }

    async function loadUsers() {
        try {
            const result = await (await fetch('../api/admin/users.php')).json();
            if (!result.success) throw new Error(result.message);
            users = result.data.sort((a, b) => a.serial_no - b.serial_no);
            fillUsers();
        } catch (e) {
            $id('userSelect').innerHTML = '<option value="">Error loading users</option>';
        }
    }

    function fillUsers() {
        const q = $id('userSearch').value.trim().toLowerCase();
        const picked = $id('userSelect').value;
        const list = users.filter(u => !q || `${u.serial_no} ${u.full_name} ${u.phone}`.toLowerCase().includes(q));
        $id('userSelect').innerHTML = list.length
            ? list.map(u => `<option value="${u.id}">${u.serial_no}. ${esc(u.full_name)} (${esc(u.phone)})</option>`).join('')
            : '<option value="" disabled>No user found</option>';
        $id('userSelect').value = list.some(u => u.id == picked) ? picked : (q && list.length === 1 ? list[0].id : '');
        preview();
    }

    // ---- Add / edit -----------------------------------------------------
    function preview() {
        const box = $id('sharePreview');
        const userId = editing ? editing.user_id : $id('userSelect').value;
        const u = users.find(x => x.id == userId);
        const amount = Number($id('invAmount').value);
        if (!u || !(amount > 0)) { box.textContent = `Every ${money(threshold)} of points + investment earns 1 share.`; return; }
        const before = Number(u.total_points) + Number(u.total_investment_amount);
        const after = before + amount - (editing ? Number(editing.amount) : 0);
        const steps = Math.floor(after / threshold) - Math.floor(before / threshold);
        const held = Number(u.total_shares);
        // Same rules as the server: growing tops up to the entitlement, shrinking removes only this drop.
        const next = after >= before ? Math.max(held, Math.floor(after / threshold)) : Math.max(0, held + steps);
        box.textContent = `Points + investment: ${money(before)} → ${money(after)}. Shares: ${held} → ${next}.`;
    }

    function openForm(row) {
        editing = row || null;
        const form = $id('investmentForm');
        form.reset();
        form.elements.action.value = row ? 'edit' : 'add';
        form.elements.investment_id.value = row ? row.id : '';
        $id('investmentModalTitle').textContent = row ? `Edit Investment (ID ${row.id})` : 'Add Investment';
        $id('investmentSubmit').textContent = row ? 'Save Changes' : 'Add Investment';
        $id('userPickGroup').style.display = row ? 'none' : '';
        $id('userFixed').style.display = row ? '' : 'none';
        $id('reasonGroup').style.display = row ? '' : 'none';
        $id('invDate').max = today();
        $id('invDate').value = row ? row.created_at.slice(0, 10) : today();
        if (row) {
            $id('userFixed').innerHTML = `<div class="fw-bold">${esc(row.full_name)}</div>
                <div class="small text-muted">${esc(row.phone)} · wrong person? Reverse this entry and add a new one.</div>`;
            $id('invAmount').value = row.amount;
            $id('invMode').value = row.payment_mode || '';
            $id('invRef').value = row.reference_no || '';
            $id('invNote').value = row.note || '';
            preview();
        } else {
            $id('userSelect').value = '';
            fillUsers();
        }
        show('investmentModal');
    }

    async function submitForm(form, button) {
        const label = button.innerHTML;
        button.disabled = true;
        button.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Saving...';
        try {
            const result = await (await fetch(API, {method: 'POST', body: new FormData(form)})).json();
            if (!result.success) { showToast.error(result.message || 'Could not save'); return; }
            showToast.success(result.message);
            closeAll();
            await Promise.all([loadInvestments(), loadUsers()]);
        } catch (e) {
            console.error(e);
            showToast.error('No reply from the server. Check the list before trying again.');
            loadInvestments();
        } finally {
            button.disabled = false;
            button.innerHTML = label;
        }
    }

    function openReverse(row) {
        const form = $id('reverseForm');
        form.reset();
        form.elements.investment_id.value = row.id;
        $id('reverseText').textContent = `Reverse ${money(row.amount)} for ${row.full_name}, dated ${fmtDate(row.created_at)}?`;
        show('reverseModal');
    }

    async function openHistory(row) {
        $id('historyTitle').textContent = `Change history · ${row.full_name}`;
        $id('historyBody').innerHTML = '<div class="text-center py-4"><span class="spinner-border spinner-border-sm"></span></div>';
        show('historyModal');
        try {
            const result = await (await fetch(`${API}?action=history&id=${row.id}`)).json();
            if (!result.success) throw new Error(result.message);
            $id('historyBody').innerHTML = result.data.length ? result.data.map(h => `
                <div class="border-bottom py-2">
                    <div class="fw-bold text-capitalize">${esc(h.action)} <span class="small text-muted fw-normal">${fmtDate(h.created_at)} ${esc(h.created_at.slice(11, 16))} · ${esc(h.admin_name || 'Admin')}</span></div>
                    ${h.action === 'added' ? `<div class="small">Amount: ${money(h.new_amount)}</div>` : ''}
                    ${h.changes ? `<div class="small" style="white-space:pre-line;">${esc(h.changes)}</div>` : ''}
                    ${Number(h.share_change) ? `<div class="small">Shares: ${h.share_change > 0 ? '+' : ''}${h.share_change}</div>` : ''}
                    ${h.reason ? `<div class="small text-muted">Reason: ${esc(h.reason)}</div>` : ''}
                </div>`).join('')
                : `<p class="text-muted mb-0">No changes recorded. Entered ${fmtDate(row.created_at)}.</p>`;
        } catch (e) {
            $id('historyBody').innerHTML = '<p class="text-danger mb-0">Could not load the history.</p>';
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        loadInvestments();
        loadUsers();

        $id('addInvestmentBtn').addEventListener('click', () => openForm(null));
        document.querySelectorAll('[data-close-modal]').forEach(b => b.addEventListener('click', closeAll));
        document.querySelectorAll('.modal-overlay').forEach(m => m.addEventListener('click', e => { if (e.target === m) closeAll(); }));

        // Delegated on document: DataTables' responsive mode moves buttons into child rows.
        document.addEventListener('click', e => {
            const btn = e.target.closest('[data-act]');
            const row = btn && rows.find(r => r.id == btn.dataset.id);
            if (!row) return;
            ({edit: openForm, reverse: openReverse, history: openHistory})[btn.dataset.act](row);
        });

        $id('userSearch').addEventListener('input', fillUsers);
        $id('userSelect').addEventListener('change', preview);
        $id('invAmount').addEventListener('input', preview);
        ['fStatus', 'fFrom', 'fTo'].forEach(id => $id(id).addEventListener('change', render));
        $id('fClear').addEventListener('click', () => { ['fStatus', 'fFrom', 'fTo'].forEach(id => { $id(id).value = ''; }); render(); });

        $id('investmentForm').addEventListener('submit', function (e) {
            e.preventDefault();
            if (!editing && !$id('userSelect').value) { showToast.error('Please select a user.'); return; }
            submitForm(this, $id('investmentSubmit'));
        });
        $id('reverseForm').addEventListener('submit', function (e) {
            e.preventDefault();
            submitForm(this, this.querySelector('[type="submit"]'));
        });
    });
})();
