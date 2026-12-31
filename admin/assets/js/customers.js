document.addEventListener('DOMContentLoaded', () => {
  const rows = Array.from(document.querySelectorAll('.customers-row'));
  const customersTable = document.querySelector('.customers-table');
  const customersBody = customersTable || document;
  const searchForm = document.querySelector('.customers-search-form');
  const filterButton = document.querySelector('.btn-filter');
  const filterDropdown = document.getElementById('customersFilterDropdown');
  const filterMemberSelect = document.getElementById('filterMemberLevel');
  const filterStatusSelect = document.getElementById('filterCustomerStatus');
  const filterResetButton = document.querySelector('.btn-filter-clear');
  const filterApplyButton = document.querySelector('.btn-filter-apply');
  const searchInput = document.querySelector('.admin-search-box input');
  const searchButton = document.querySelector('.admin-search-submit');
  const showAllButton = document.querySelector('.admin-show-all');
  const updateUrl = customersTable?.dataset.updateUrl || window.location.pathname;
  const filters = {
    query: '',
    memberLevel: '',
    status: '',
  };

  const buildMemberLevelClassName = (memberLevel) =>
    `member-level ${String(memberLevel || '')
      .trim()
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')}`;

  const renderActionButtons = (actionsCell) => {
    if (!actionsCell) return;

    actionsCell.innerHTML = '';

    const editButton = document.createElement('button');
    editButton.type = 'button';
    editButton.className = 'icon-btn-small edit-status';
    editButton.setAttribute('aria-label', 'Edit status');
    editButton.innerHTML = '<i class="fa-regular fa-pen-to-square"></i>';

    const referralButton = document.createElement('button');
    referralButton.type = 'button';
    referralButton.className = 'icon-btn-small claim-store-referral';
    referralButton.setAttribute('aria-label', 'Claim store referral reward');
    referralButton.innerHTML = '<i class="fa-solid fa-gift"></i>';

    const storeCreditButton = document.createElement('button');
    storeCreditButton.type = 'button';
    storeCreditButton.className = 'icon-btn-small add-store-credit';
    storeCreditButton.setAttribute('aria-label', 'Add store purchase credit');
    storeCreditButton.innerHTML = '<i class="fa-solid fa-receipt"></i>';

    actionsCell.appendChild(editButton);
    actionsCell.appendChild(referralButton);
    actionsCell.appendChild(storeCreditButton);
  };

  const clearStatusClasses = (el) => {
    if (!el) return;
    el.classList.remove('active', 'suspended', 'banned');
  };

  const applyStatusToRow = (row, status) => {
    const statusSpan = row.querySelector('.customer-status');
    const actionsCell = row.querySelector('.customer-actions');

    if (statusSpan) {
      clearStatusClasses(statusSpan);
      statusSpan.textContent = status;
      statusSpan.classList.add('customer-status', status.toLowerCase());
    }

    if (actionsCell) {
      renderActionButtons(actionsCell);
    }

    row.dataset.status = status;
  };

  const applyMemberLevelToRow = (row, memberLevel) => {
    const memberLevelSpan = row.querySelector('.member-level');
    if (!memberLevelSpan) return;

    memberLevelSpan.className = buildMemberLevelClassName(memberLevel);
    memberLevelSpan.textContent = memberLevel;
    row.dataset.memberLevel = memberLevel;
  };

  const createStatusSelect = (current) => {
    const select = document.createElement('select');
    select.className = 'status-select';
    ['Active', 'Suspended', 'Banned'].forEach((value) => {
      const opt = document.createElement('option');
      opt.value = value;
      opt.textContent = value;
      if (value.toLowerCase() === current.toLowerCase()) {
        opt.selected = true;
      }
      select.appendChild(opt);
    });
    return select;
  };

  const filterRows = () => {
    rows.forEach((row) => {
      const haystack = [
        row.dataset.id,
        row.dataset.name,
        row.dataset.email,
      ]
        .join(' ')
        .toLowerCase();

      const matchesQuery =
        filters.query === '' || haystack.includes(filters.query);
      const matchesMemberLevel =
        filters.memberLevel === '' ||
        (row.dataset.memberLevel || '').toLowerCase() === filters.memberLevel;
      const matchesStatus =
        filters.status === '' ||
        (row.dataset.status || '').toLowerCase() === filters.status;

      row.hidden = !(matchesQuery && matchesMemberLevel && matchesStatus);
    });
  };

  const updateCustomerStatus = async (customerId, status) => {
    const formData = new FormData();
    formData.append('action', 'update_status');
    formData.append('customer_id', customerId);
    formData.append('status', status.toLowerCase());

    const response = await fetch(updateUrl, {
      method: 'POST',
      body: formData,
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
      },
    });

    const payload = await response.json();

    if (!response.ok || !payload.success) {
      throw new Error(payload.message || 'Unable to update status.');
    }

    return payload;
  };

  const addStorePurchaseCredit = async (customerId, amount, referenceNo, note) => {
    const formData = new FormData();
    formData.append('action', 'add_store_purchase_credit');
    formData.append('customer_id', customerId);
    formData.append('amount', amount);
    formData.append('reference_no', referenceNo || '');
    formData.append('note', note || '');

    const response = await fetch(updateUrl, {
      method: 'POST',
      body: formData,
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
      },
    });

    const payload = await response.json();

    if (!response.ok || !payload.success) {
      throw new Error(payload.message || 'Unable to add store purchase credit.');
    }

    return payload;
  };

  const claimStoreReferralReward = async (
    customerId,
    referrerCustomerId,
    purchaseAmount,
    referenceNo,
    note,
    countTowardMembership
  ) => {
    const formData = new FormData();
    formData.append('action', 'claim_store_referral_reward');
    formData.append('customer_id', customerId);
    formData.append('referrer_customer_id', referrerCustomerId);
    formData.append('purchase_amount', purchaseAmount);
    formData.append('reference_no', referenceNo || '');
    formData.append('note', note || '');
    formData.append('count_toward_membership', countTowardMembership ? '1' : '0');

    const response = await fetch(updateUrl, {
      method: 'POST',
      body: formData,
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
      },
    });

    const payload = await response.json();

    if (!response.ok || !payload.success) {
      throw new Error(payload.message || 'Unable to claim store referral reward.');
    }

    return payload;
  };

  const promptStorePurchaseCredit = async (row) => {
    const customerName = row.dataset.name || 'this customer';

    if (typeof Swal === 'undefined') {
      const amountValue = window.prompt(`Enter the store purchase amount for ${customerName}:`, '');
      if (amountValue === null) return null;

      const parsedAmount = Number.parseFloat(amountValue);
      if (!Number.isFinite(parsedAmount) || parsedAmount <= 0) {
        throw new Error('Please enter a valid amount greater than zero.');
      }

      const referenceNo = window.prompt('Reference number or receipt number (optional):', '');
      if (referenceNo === null) return null;

      const note = window.prompt('Note (optional):', '');
      if (note === null) return null;

      return {
        amount: parsedAmount,
        referenceNo,
        note,
      };
    }

    const result = await Swal.fire({
      title: 'Add Store Purchase Credit',
      html: `
        <div class="customer-credit-form">
          <label class="customer-credit-field">
            <span>Amount (MMK)</span>
            <input id="storeCreditAmount" class="swal2-input" type="number" min="0.01" step="0.01" placeholder="Enter amount">
          </label>
          <label class="customer-credit-field">
            <span>Reference No. (Optional)</span>
            <input id="storeCreditReference" class="swal2-input" type="text" placeholder="Receipt or invoice number">
          </label>
          <label class="customer-credit-field">
            <span>Note (Optional)</span>
            <textarea id="storeCreditNote" class="swal2-textarea" placeholder="Physical store purchase note"></textarea>
          </label>
        </div>
      `,
      focusConfirm: false,
      showCancelButton: true,
      confirmButtonText: 'Save',
      cancelButtonText: 'Cancel',
      preConfirm: () => {
        const amountInput = document.getElementById('storeCreditAmount');
        const referenceInput = document.getElementById('storeCreditReference');
        const noteInput = document.getElementById('storeCreditNote');
        const amount = Number.parseFloat(amountInput?.value || '');

        if (!Number.isFinite(amount) || amount <= 0) {
          Swal.showValidationMessage('Please enter a valid amount greater than zero.');
          return false;
        }

        return {
          amount,
          referenceNo: referenceInput?.value || '',
          note: noteInput?.value || '',
        };
      },
    });

    if (!result.isConfirmed) {
      return null;
    }

    return result.value;
  };

  const promptStoreReferralReward = async (row) => {
    const customerName = row.dataset.name || 'this customer';

    if (typeof Swal === 'undefined') {
      const purchaseAmountValue = window.prompt(
        `Enter the in-store purchase amount for ${customerName}:`,
        ''
      );
      if (purchaseAmountValue === null) return null;

      const purchaseAmount = Number.parseFloat(purchaseAmountValue);
      if (!Number.isFinite(purchaseAmount) || purchaseAmount <= 0) {
        throw new Error('Please enter a valid purchase amount greater than zero.');
      }

      const referrerCustomerId = window.prompt(
        'Enter the referrer customer ID from the portfolio card:',
        ''
      );
      if (referrerCustomerId === null) return null;
      if (!String(referrerCustomerId).trim()) {
        throw new Error('Referrer customer ID is required.');
      }

      const referenceNo = window.prompt('Receipt or invoice number (optional):', '');
      if (referenceNo === null) return null;

      const note = window.prompt('Note (optional):', '');
      if (note === null) return null;

      const countTowardMembership = window.confirm(
        'Should the net paid amount count toward membership spend?'
      );

      return {
        referrerCustomerId,
        purchaseAmount,
        referenceNo,
        note,
        countTowardMembership,
      };
    }

    const result = await Swal.fire({
      title: 'Claim Store Referral Reward',
      html: `
        <div class="customer-credit-form">
          <label class="customer-credit-field">
            <span>Referrer Customer ID</span>
            <input id="storeReferralReferrerId" class="swal2-input" type="text" placeholder="Enter customer ID from portfolio card">
          </label>
          <label class="customer-credit-field">
            <span>Purchase Amount (MMK)</span>
            <input id="storeReferralPurchaseAmount" class="swal2-input" type="number" min="0.01" step="0.01" placeholder="Enter purchase amount">
          </label>
          <label class="customer-credit-field">
            <span>Receipt No. (Optional)</span>
            <input id="storeReferralReference" class="swal2-input" type="text" placeholder="Receipt or invoice number">
          </label>
          <label class="customer-credit-field">
            <span>Note (Optional)</span>
            <textarea id="storeReferralNote" class="swal2-textarea" placeholder="Physical store referral note"></textarea>
          </label>
          <label class="customer-credit-field" style="align-items:flex-start;">
            <span style="display:flex;align-items:center;gap:8px;font-weight:600;">
              <input id="storeReferralCountTowardMembership" type="checkbox" checked>
              Count net paid amount toward membership spend
            </span>
          </label>
        </div>
      `,
      focusConfirm: false,
      showCancelButton: true,
      confirmButtonText: 'Claim reward',
      cancelButtonText: 'Cancel',
      preConfirm: () => {
        const referrerCustomerIdInput = document.getElementById('storeReferralReferrerId');
        const purchaseAmountInput = document.getElementById('storeReferralPurchaseAmount');
        const referenceInput = document.getElementById('storeReferralReference');
        const noteInput = document.getElementById('storeReferralNote');
        const countTowardMembershipInput = document.getElementById(
          'storeReferralCountTowardMembership'
        );
        const referrerCustomerId = referrerCustomerIdInput?.value?.trim() || '';
        const purchaseAmount = Number.parseFloat(purchaseAmountInput?.value || '');

        if (!referrerCustomerId) {
          Swal.showValidationMessage('Please enter the referrer customer ID from the portfolio card.');
          return false;
        }

        if (!Number.isFinite(purchaseAmount) || purchaseAmount <= 0) {
          Swal.showValidationMessage('Please enter a valid purchase amount greater than zero.');
          return false;
        }

        return {
          referrerCustomerId,
          purchaseAmount,
          referenceNo: referenceInput?.value || '',
          note: noteInput?.value || '',
          countTowardMembership: countTowardMembershipInput?.checked !== false,
        };
      },
    });

    if (!result.isConfirmed) {
      return null;
    }

    return result.value;
  };

  let currentlyEditingRow = null;

  const resetRowFromDataset = (row) => {
    if (!row) return;
    const status = row.dataset.status || row.dataset.originalStatus;
    if (status) {
      applyStatusToRow(row, status);
    }
    row.classList.remove('editing');
  };

  const enterEditMode = (row) => {
    if (row.classList.contains('editing')) return;

    if (currentlyEditingRow && currentlyEditingRow !== row) {
      resetRowFromDataset(currentlyEditingRow);
    }

    row.classList.add('editing');
    currentlyEditingRow = row;

    const statusSpan = row.querySelector('.customer-status');
    const actionsCell = row.querySelector('.customer-actions');

    if (!statusSpan || !actionsCell) return;

    const originalStatus = row.dataset.status || statusSpan.textContent.trim();
    row.dataset.originalStatus = originalStatus;

    statusSpan.innerHTML = '';
    actionsCell.innerHTML = '';

    const statusSelect = createStatusSelect(originalStatus);
    statusSpan.appendChild(statusSelect);

    const confirmButton = document.createElement('button');
    confirmButton.type = 'button';
    confirmButton.className = 'icon-btn-small status-confirm';
    confirmButton.setAttribute('aria-label', 'Confirm status');
    confirmButton.innerHTML = '<i class="fa-solid fa-check"></i>';

    const cancelButton = document.createElement('button');
    cancelButton.type = 'button';
    cancelButton.className = 'icon-btn-small status-cancel';
    cancelButton.setAttribute('aria-label', 'Cancel');
    cancelButton.innerHTML = '<i class="fa-solid fa-xmark"></i>';

    actionsCell.appendChild(confirmButton);
    actionsCell.appendChild(cancelButton);

    confirmButton.addEventListener('click', (event) => {
      event.stopPropagation();

      const newStatus = statusSelect.value;

      const proceed = async (confirmed) => {
        if (!confirmed) {
          applyStatusToRow(row, originalStatus);
          row.classList.remove('editing');
          currentlyEditingRow = null;
          return;
        }

        try {
          const payload = await updateCustomerStatus(row.dataset.id, newStatus);
          applyStatusToRow(row, payload.status_label);
          row.dataset.status = payload.status_label;
          row.classList.remove('editing');
          currentlyEditingRow = null;
          filterRows();
        } catch (error) {
          applyStatusToRow(row, originalStatus);
          row.classList.remove('editing');
          currentlyEditingRow = null;

          if (typeof Swal !== 'undefined') {
            Swal.fire({
              title: 'Update failed',
              text: error.message,
              icon: 'error',
              confirmButtonText: 'OK',
            });
          }
        }
      };

      if (typeof Swal !== 'undefined') {
        Swal.fire({
          title: 'Confirm status update?',
          text: 'Are you sure you want to save this change?',
          icon: 'question',
          showCancelButton: true,
          confirmButtonText: 'Yes, confirm',
          cancelButtonText: 'No, cancel',
        }).then((result) => {
          proceed(result.isConfirmed);
        });
      } else {
        proceed(true);
      }
    });

    cancelButton.addEventListener('click', (event) => {
      event.stopPropagation();
      applyStatusToRow(row, originalStatus);
      row.classList.remove('editing');
      currentlyEditingRow = null;
    });
  };

  customersBody?.addEventListener('click', (event) => {
    const icon = event.target.closest('.edit-status');
    if (!icon) return;
    event.stopPropagation();
    const row = icon.closest('.customers-row');
    if (!row) return;
    enterEditMode(row);
  });

  customersBody?.addEventListener('click', async (event) => {
    const button = event.target.closest('.claim-store-referral');
    if (!button) return;

    event.stopPropagation();
    const row = button.closest('.customers-row');
    if (!row) return;

    try {
      const formValues = await promptStoreReferralReward(row);
      if (!formValues) return;

      const payload = await claimStoreReferralReward(
        row.dataset.id,
        formValues.referrerCustomerId,
        formValues.purchaseAmount,
        formValues.referenceNo,
        formValues.note,
        formValues.countTowardMembership
      );

      applyMemberLevelToRow(row, payload.member_level);
      filterRows();

      if (typeof Swal !== 'undefined') {
        const membershipText = payload.counted_toward_membership
          ? ` Net paid amount ${payload.net_paid_amount_label} was added to membership spend. Current total spend: ${payload.total_spent_label}.`
          : ' Membership spend was not updated.';

        Swal.fire({
          title: 'Referral reward claimed',
          text: `${payload.customer_name} received ${payload.reward_amount_label} off from ${payload.referrer_name} (${payload.referrer_customer_id}). Customer pays ${payload.net_paid_amount_label}.${membershipText}`,
          icon: 'success',
          confirmButtonText: 'OK',
        });
      }
    } catch (error) {
      if (typeof Swal !== 'undefined') {
        Swal.fire({
          title: 'Unable to claim reward',
          text: error.message,
          icon: 'error',
          confirmButtonText: 'OK',
        });
      }
    }
  });

  customersBody?.addEventListener('click', async (event) => {
    const button = event.target.closest('.add-store-credit');
    if (!button) return;

    event.stopPropagation();
    const row = button.closest('.customers-row');
    if (!row) return;

    try {
      const formValues = await promptStorePurchaseCredit(row);
      if (!formValues) return;

      const payload = await addStorePurchaseCredit(
        row.dataset.id,
        formValues.amount,
        formValues.referenceNo,
        formValues.note
      );

      applyMemberLevelToRow(row, payload.member_level);
      filterRows();

      if (typeof Swal !== 'undefined') {
        Swal.fire({
          title: 'Membership updated',
          text: `${payload.customer_name} received ${payload.credited_amount_label} in store purchase credit. Current total spend: ${payload.total_spent_label}.`,
          icon: 'success',
          confirmButtonText: 'OK',
        });
      }
    } catch (error) {
      if (typeof Swal !== 'undefined') {
        Swal.fire({
          title: 'Unable to add credit',
          text: error.message,
          icon: 'error',
          confirmButtonText: 'OK',
        });
      }
    }
  });

  const toggleFilterDropdown = () => {
    if (!filterDropdown) return;
    const isOpen = filterDropdown.classList.contains('open');
    filterDropdown.classList.toggle('open', !isOpen);
    filterDropdown.setAttribute('aria-hidden', isOpen ? 'true' : 'false');
  };

  filterButton?.addEventListener('click', (event) => {
    event.stopPropagation();
    toggleFilterDropdown();
  });

  document.addEventListener('click', (event) => {
    if (!filterDropdown || !filterDropdown.classList.contains('open')) return;
    if (
      event.target.closest('.filter-dropdown') ||
      event.target.closest('.btn-filter')
    ) {
      return;
    }
    filterDropdown.classList.remove('open');
    filterDropdown.setAttribute('aria-hidden', 'true');
  });

  filterResetButton?.addEventListener('click', () => {
    if (searchInput) searchInput.value = '';
    if (filterMemberSelect) filterMemberSelect.value = '';
    if (filterStatusSelect) filterStatusSelect.value = '';
    filters.query = '';
    filters.memberLevel = '';
    filters.status = '';
    filterRows();
  });

  filterApplyButton?.addEventListener('click', () => {
    filters.memberLevel = (filterMemberSelect?.value || '').trim().toLowerCase();
    filters.status = (filterStatusSelect?.value || '').trim().toLowerCase();
    filterRows();
    filterDropdown?.classList.remove('open');
    filterDropdown?.setAttribute('aria-hidden', 'true');
  });

  const applySearch = () => {
    filters.query = (searchInput?.value || '').trim().toLowerCase();
    filterRows();
  };

  searchForm?.addEventListener('submit', (event) => {
    event.preventDefault();
    applySearch();
  });

  searchButton?.addEventListener('click', (event) => {
    event.preventDefault();
    applySearch();
  });

  showAllButton?.addEventListener('click', (event) => {
    event.preventDefault();
    if (searchInput) searchInput.value = '';
    if (filterMemberSelect) filterMemberSelect.value = '';
    if (filterStatusSelect) filterStatusSelect.value = '';
    filters.query = '';
    filters.memberLevel = '';
    filters.status = '';
    filterRows();
  });

  searchInput?.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
      event.preventDefault();
      applySearch();
    }
  });

  applySearch();
});

