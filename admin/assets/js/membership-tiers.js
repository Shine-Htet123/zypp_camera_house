document.addEventListener('DOMContentLoaded', () => {
  const pageUrl = window.location.href;
  const container = document.querySelector('.membership-left');
  const cardsWrap = document.querySelector('.tier-cards');
  const template = document.getElementById('tierEditTemplate');
  const createCard = document.querySelector('.membership-right .tier-form-card');
  const createForm = createCard?.querySelector('form.tier-form');
  const createSubmit = createCard?.querySelector('[data-create-submit]');
  const createReset = createCard?.querySelector('.btn-reset');
  const discountCard = document.querySelector('[data-membership-discount-card]');
  const discountForm = discountCard?.querySelector('[data-membership-discount-form]');
  const discountSave = discountCard?.querySelector('[data-discount-save]');
  const discountReset = discountCard?.querySelector('[data-discount-reset]');
  const discountTierSelect = discountForm?.querySelector('[name="discount_tier_id"]');
  const discountTargetTypeSelect = discountForm?.querySelector('[name="target_type"]');
  const discountTargetSelect = discountForm?.querySelector('[data-discount-target-select]');
  const targetSearchRow = discountForm?.querySelector('[data-product-search-row]');
  const targetSearchInput = discountForm?.querySelector('[data-target-search]');
  const targetSearchStatus = discountForm?.querySelector('[data-target-search-status]');
  const discountRuleIdField = discountForm?.querySelector('[name="membership_discount_id"]');
  const rulesList = discountCard?.querySelector('[data-membership-rules-list]');
  const rulesCount = discountCard?.querySelector('[data-membership-rules-count]');
  const discountEmptyState = discountCard?.querySelector('[data-membership-empty-state]');
  const discountState = window.adminMembershipDiscountState || {};
  const targets = discountState.targets || {};
  let tiersState = Array.isArray(discountState.tiers) ? discountState.tiers : [];
  let rulesByTier = discountState.rulesByTier || {};
  let selectedTierId = Number(discountState.selectedTierId || 0);
  let activeEditCard = null;

  const showAlert = async (options) => {
    if (window.Swal) {
      return Swal.fire(options);
    }
    const message = options?.text || options?.title || '';
    if (message) alert(message);
    return null;
  };

  const escapeHtml = (value) => String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');

  const formatNumber = (value) => {
    if (!value && value !== 0) return '';
    const numeric = String(value).replace(/[^\d.]/g, '');
    if (!numeric) return '';
    return Number(numeric).toLocaleString('en-US');
  };

  const normalizeSearchValue = (value) => String(value || '')
    .toLowerCase()
    .replace(/\s+/g, ' ')
    .trim();

  const buildRange = (min, max) => {
    const minText = formatNumber(min);
    const maxText = formatNumber(max);
    if (minText && maxText) {
      if (Number(String(min).replace(/[^\d.]/g, '')) <= 0) {
        return `<${maxText} MMK`;
      }
      return `${minText} MMK - ${maxText} MMK`;
    }
    if (!minText && maxText) {
      return `<${maxText} MMK`;
    }
    if (minText && !maxText) {
      return `>${minText} MMK`;
    }
    return '';
  };

  const buildReferralValue = (type, value) => {
    if (value === null || value === undefined || value === '') {
      return 'Not set';
    }
    const formatted = formatNumber(value);
    if (!formatted) {
      return 'Not set';
    }
    return String(type).toLowerCase() === 'fixed' ? `${formatted} MMK` : `${formatted}%`;
  };

  const syncUnit = (select) => {
    if (!select) return;
    const targetId = select.dataset.unitTarget;
    if (!targetId) return;
    const unitEl = document.getElementById(targetId);
    if (!unitEl) return;
    unitEl.textContent = String(select.value).toLowerCase() === 'fixed' ? 'MMK' : '%';
  };

  const syncUnits = (root = document) => {
    root.querySelectorAll('[data-unit-target]').forEach((select) => {
      if (select.dataset.unitBound === 'yes') {
        syncUnit(select);
        return;
      }
      syncUnit(select);
      select.addEventListener('change', () => syncUnit(select));
      select.dataset.unitBound = 'yes';
    });
  };

  const requestJson = async (formData) => {
    window.AdminLoading?.show('Saving changes...');
    try {
      const response = await fetch(pageUrl, {
        method: 'POST',
        body: formData,
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          Accept: 'application/json',
        },
      });
      const payload = await response.json().catch(() => null);
      if (!response.ok || !payload?.success) {
        throw new Error(payload?.message || 'Request failed.');
      }
      return payload;
    } finally {
      window.AdminLoading?.hide();
    }
  };

  const setSelectedTier = (tierId) => {
    const numericId = Number(tierId || 0);
    const hasTier = tiersState.some((tier) => Number(tier.id || 0) === numericId);
    if (hasTier) {
      selectedTierId = numericId;
    } else {
      selectedTierId = Number(tiersState[0]?.id || 0);
    }

    if (discountTierSelect) {
      discountTierSelect.value = selectedTierId > 0 ? String(selectedTierId) : '';
    }
    cardsWrap?.querySelectorAll('.tier-card').forEach((card) => {
      card.classList.toggle('is-active', Number(card.dataset.tierId || 0) === selectedTierId);
    });
  };

  const syncTierOptions = () => {
    if (!discountTierSelect) return;
    discountTierSelect.innerHTML = tiersState.map((tier) => (
      `<option value="${Number(tier.id || 0)}">${escapeHtml(tier.tier_name || '')}</option>`
    )).join('');
    const hasTiers = tiersState.length > 0;
    if (discountEmptyState) {
      discountEmptyState.classList.toggle('is-hidden', hasTiers);
    }
    discountForm?.querySelectorAll('input, select')?.forEach((field) => {
      if (field.name === 'membership_action') return;
      field.disabled = !hasTiers;
    });
    if (discountSave) discountSave.disabled = !hasTiers;
    if (discountReset) discountReset.disabled = !hasTiers;
    setSelectedTier(selectedTierId);
  };

  const renderCards = (tiers) => {
    if (!cardsWrap) return;
    tiersState = Array.isArray(tiers) ? tiers : [];
    activeEditCard = null;
    cardsWrap.innerHTML = tiersState.map((tier) => `
      <article
        class="tier-card${Number(tier.id || 0) === selectedTierId ? ' is-active' : ''}"
        data-tier-id="${Number(tier.id || 0)}"
        data-tier-title="${escapeHtml(tier.tier_name || '')}"
        data-tier-range="${escapeHtml(tier.range || '')}"
        data-tier-min="${escapeHtml(tier.min_spent ?? '')}"
        data-tier-max="${escapeHtml(tier.max_spent ?? '')}"
        data-tier-ref-type="${escapeHtml(tier.referral_discount_type_label || '')}"
        data-tier-ref-value="${escapeHtml(tier.referral_discount_value ?? '')}"
        data-tier-discount-count="${Number(tier.membership_discount_count || 0)}"
      >
        <h3>${escapeHtml(tier.tier_name || '')}</h3>
        <p class="tier-range">${escapeHtml(buildRange(tier.min_spent, tier.max_spent))}</p>
        <div class="tier-divider" aria-hidden="true"></div>
        <div class="tier-details">
          <div class="tier-detail">
            <span class="tier-detail-label">Referral Type</span>
            <strong class="tier-detail-value">${escapeHtml(tier.referral_discount_type_label || 'Not set')}</strong>
          </div>
          <div class="tier-detail">
            <span class="tier-detail-label">Referral Value</span>
            <strong class="tier-detail-value">${escapeHtml(buildReferralValue(tier.referral_discount_type, tier.referral_discount_value))}</strong>
          </div>
          <div class="tier-detail">
            <span class="tier-detail-label">Discount Rules</span>
            <strong class="tier-detail-value">${Number(tier.membership_discount_count || 0)}</strong>
          </div>
        </div>
        <button type="button" class="tier-manage-btn" data-manage-tier>Manage Member Discounts</button>
        <div class="tier-actions">
          <button type="button" class="icon-btn edit-tier" aria-label="Edit tier">
            <i class="fa-regular fa-pen-to-square"></i>
          </button>
          <button type="button" class="icon-btn delete delete-tier" aria-label="Delete tier">
            <i class="fa-regular fa-trash-can"></i>
          </button>
        </div>
        <form class="tier-delete-form" method="post">
          <input type="hidden" name="membership_action" value="delete">
          <input type="hidden" name="tier_id" value="${Number(tier.id || 0)}">
        </form>
      </article>
    `).join('');
    syncTierOptions();
  };

  const getTargetCollection = () => {
    const targetType = String(discountTargetTypeSelect?.value || 'product').toLowerCase();
    if (targetType === 'category') return Array.isArray(targets.categories) ? targets.categories : [];
    if (targetType === 'brand') return Array.isArray(targets.brands) ? targets.brands : [];
    return Array.isArray(targets.products) ? targets.products : [];
  };

  const getFilteredTargetCollection = () => {
    const options = getTargetCollection();
    const targetType = String(discountTargetTypeSelect?.value || 'product').toLowerCase();
    const query = normalizeSearchValue(targetSearchInput?.value || '');
    if (targetType !== 'product' || query === '') {
      return options;
    }

    return options.filter((item) => {
      const haystack = normalizeSearchValue(`${item.name || ''} ${item.meta || ''}`);
      return haystack.includes(query);
    });
  };

  const syncTargetSearchVisibility = () => {
    const isProduct = String(discountTargetTypeSelect?.value || 'product').toLowerCase() === 'product';
    targetSearchRow?.classList.toggle('is-hidden', !isProduct);

    if (!isProduct && targetSearchInput) {
      targetSearchInput.value = '';
    }

    if (!isProduct && targetSearchStatus) {
      targetSearchStatus.textContent = '';
      targetSearchStatus.classList.add('is-hidden');
    }
  };

  const syncTargetOptions = (preferredValue = '') => {
    if (!discountTargetSelect) return;
    const allOptions = getTargetCollection();
    const options = getFilteredTargetCollection();
    const isProduct = String(discountTargetTypeSelect?.value || 'product').toLowerCase() === 'product';

    if (options.length === 0) {
      discountTargetSelect.innerHTML = '<option value="">No matching targets found</option>';
      discountTargetSelect.value = '';
      discountTargetSelect.disabled = true;
    } else {
      discountTargetSelect.disabled = false;
      discountTargetSelect.innerHTML = options.map((item) => {
        const meta = item.meta ? ` (${item.meta})` : '';
        return `<option value="${Number(item.id || 0)}">${escapeHtml(`${item.name || ''}${meta}`)}</option>`;
      }).join('');
    }

    if (targetSearchStatus) {
      if (isProduct) {
        const rawQuery = String(targetSearchInput?.value || '').trim();
        targetSearchStatus.textContent = rawQuery === ''
          ? `${allOptions.length} product option${allOptions.length === 1 ? '' : 's'} available`
          : `${options.length} match${options.length === 1 ? '' : 'es'} for "${rawQuery}"`;
        targetSearchStatus.classList.remove('is-hidden');
      } else {
        targetSearchStatus.textContent = '';
        targetSearchStatus.classList.add('is-hidden');
      }
    }

    if (options.length === 0) {
      return;
    }

    discountTargetSelect.innerHTML = options.map((item) => {
      const meta = item.meta ? ` (${item.meta})` : '';
      return `<option value="${Number(item.id || 0)}">${escapeHtml(`${item.name || ''}${meta}`)}</option>`;
    }).join('');

    if (preferredValue && options.some((item) => String(item.id) === String(preferredValue))) {
      discountTargetSelect.value = String(preferredValue);
    } else if (options[0]) {
      discountTargetSelect.value = String(options[0].id);
    }
  };

  const resetDiscountForm = () => {
    if (!discountForm) return;
    discountForm.reset();
    if (targetSearchInput) {
      targetSearchInput.value = '';
    }
    discountRuleIdField.value = '0';
    discountSave.textContent = 'Create Rule';
    setSelectedTier(selectedTierId);
    syncTargetSearchVisibility();
    syncTargetOptions();
    syncUnits(discountCard || document);
  };

  const renderRules = () => {
    if (!rulesList) return;
    const rules = Array.isArray(rulesByTier[selectedTierId]) ? rulesByTier[selectedTierId] : [];
    if (rulesCount) {
      rulesCount.textContent = String(rules.length);
    }

    if (rules.length === 0) {
      rulesList.innerHTML = `
        <div class="membership-rule-empty">
          No member discount rules yet for this tier.
        </div>
      `;
      return;
    }

    rulesList.innerHTML = rules.map((rule) => `
      <article
        class="membership-rule-card"
        data-rule-id="${Number(rule.membership_discount_id || 0)}"
        data-tier-id="${Number(rule.tier_id || 0)}"
        data-target-type="${escapeHtml(rule.target_type || '')}"
        data-target-id="${Number(rule.target_id || 0)}"
        data-value-type="${escapeHtml(rule.value_type || '')}"
        data-value="${escapeHtml(rule.value ?? '')}"
      >
        <div class="membership-rule-card__main">
          <div class="membership-rule-card__labels">
            <span class="membership-rule-pill">${escapeHtml(rule.target_type_label || 'Target')}</span>
            <strong>${escapeHtml(rule.target_name || '')}</strong>
          </div>
          ${rule.target_meta ? `<p>${escapeHtml(rule.target_meta)}</p>` : ''}
        </div>
        <div class="membership-rule-card__side">
          <span class="membership-rule-value">${escapeHtml(rule.value_label || '')}</span>
          <div class="membership-rule-actions">
            <button type="button" class="icon-btn edit-rule" aria-label="Edit membership rule">
              <i class="fa-regular fa-pen-to-square"></i>
            </button>
            <button type="button" class="icon-btn delete delete-rule" aria-label="Delete membership rule">
              <i class="fa-regular fa-trash-can"></i>
            </button>
          </div>
        </div>
      </article>
    `).join('');
  };

  const syncFromPayload = (payload) => {
    if (Array.isArray(payload?.tiers)) {
      renderCards(payload.tiers);
    }
    if (payload?.rules_by_tier && typeof payload.rules_by_tier === 'object') {
      rulesByTier = payload.rules_by_tier;
    }
    setSelectedTier(Number(payload?.selected_tier_id || selectedTierId));
    renderRules();
  };

  const restoreCard = (card) => {
    if (!card) return;
    const original = card.dataset.originalMarkup;
    if (!original) return;
    card.innerHTML = original;
    card.classList.remove('editing', 'exiting');
    delete card.dataset.originalMarkup;
    activeEditCard = null;
  };

  const openEdit = (card) => {
    if (!card || !template) return;
    if (activeEditCard && activeEditCard !== card) {
      restoreCard(activeEditCard);
    }
    if (card.classList.contains('editing')) return;

    const clone = template.content.cloneNode(true);
    clone.querySelector('.edit-id').value = card.dataset.tierId || '0';
    clone.querySelector('.edit-name').value = card.dataset.tierTitle || '';
    clone.querySelector('.edit-min').value = formatNumber(card.dataset.tierMin || '');
    clone.querySelector('.edit-max').value = card.dataset.tierMax ? formatNumber(card.dataset.tierMax) : '';
    clone.querySelector('.edit-ref-type').value = String(card.dataset.tierRefType || '').toLowerCase();
    clone.querySelector('.edit-ref-value').value = card.dataset.tierRefValue || '';

    card.dataset.originalMarkup = card.innerHTML;
    card.classList.add('editing');
    card.innerHTML = '';
    card.appendChild(clone);
    activeEditCard = card;
    syncUnits(card);
  };

  container?.addEventListener('click', async (event) => {
    const editBtn = event.target.closest('.edit-tier');
    const deleteBtn = event.target.closest('.delete-tier');
    const cancelBtn = event.target.closest('.btn-cancel');
    const manageBtn = event.target.closest('[data-manage-tier]');

    if (manageBtn) {
      const card = manageBtn.closest('.tier-card');
      setSelectedTier(Number(card?.dataset.tierId || 0));
      renderRules();
      resetDiscountForm();
      discountCard?.scrollIntoView({ behavior: 'smooth', block: 'start' });
      return;
    }

    if (editBtn) {
      openEdit(editBtn.closest('.tier-card'));
      return;
    }

    if (deleteBtn) {
      const card = deleteBtn.closest('.tier-card');
      const form = card?.querySelector('.tier-delete-form');
      if (!form) return;

      const confirmation = await showAlert({
        title: 'Delete member tier?',
        text: 'This action cannot be undone.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Delete',
        cancelButtonText: 'Cancel',
      });
      if (!confirmation?.isConfirmed) return;

      try {
        const payload = await requestJson(new FormData(form));
        syncFromPayload(payload);
        resetDiscountForm();
        await showAlert({
          icon: 'success',
          text: payload.message || 'Membership tier deleted successfully.',
          confirmButtonColor: '#3b2615',
        });
      } catch (error) {
        await showAlert({
          icon: 'error',
          title: 'Delete failed',
          text: error.message || 'Delete failed.',
          confirmButtonColor: '#3b2615',
        });
      }
      return;
    }

    if (cancelBtn) {
      const card = cancelBtn.closest('.tier-card');
      if (card) {
        card.classList.add('exiting');
        window.setTimeout(() => restoreCard(card), 200);
      }
    }
  });

  container?.addEventListener('submit', async (event) => {
    const form = event.target.closest('.tier-edit');
    if (!form) return;
    event.preventDefault();

    try {
      const payload = await requestJson(new FormData(form));
      syncFromPayload(payload);
      await showAlert({
        icon: 'success',
        text: payload.message || 'Membership tier saved successfully.',
        confirmButtonColor: '#3b2615',
      });
    } catch (error) {
      await showAlert({
        icon: 'error',
        title: 'Save failed',
        text: error.message || 'Save failed.',
        confirmButtonColor: '#3b2615',
      });
    }
  });

  createForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    try {
      const payload = await requestJson(new FormData(createForm));
      syncFromPayload(payload);
      createForm.reset();
      syncUnits(createCard || document);
      resetDiscountForm();
      await showAlert({
        icon: 'success',
        text: payload.message || 'Membership tier saved successfully.',
        confirmButtonColor: '#3b2615',
      });
    } catch (error) {
      await showAlert({
        icon: 'error',
        title: 'Save failed',
        text: error.message || 'Save failed.',
        confirmButtonColor: '#3b2615',
      });
    }
  });

  createSubmit?.addEventListener('click', () => {
    createForm?.requestSubmit();
  });

  createReset?.addEventListener('click', () => {
    createForm?.reset();
    syncUnits(createCard || document);
  });

  discountTargetTypeSelect?.addEventListener('change', () => {
    syncTargetSearchVisibility();
    syncTargetOptions();
  });

  targetSearchInput?.addEventListener('input', () => {
    syncTargetOptions();
  });

  discountTierSelect?.addEventListener('change', () => {
    setSelectedTier(discountTierSelect.value);
    renderRules();
    resetDiscountForm();
  });

  discountSave?.addEventListener('click', async () => {
    if (!discountForm) return;

    try {
      const payload = await requestJson(new FormData(discountForm));
      syncFromPayload(payload);
      resetDiscountForm();
      await showAlert({
        icon: 'success',
        text: payload.message || 'Membership discount rule saved successfully.',
        confirmButtonColor: '#3b2615',
      });
    } catch (error) {
      await showAlert({
        icon: 'error',
        title: 'Save failed',
        text: error.message || 'Save failed.',
        confirmButtonColor: '#3b2615',
      });
    }
  });

  discountReset?.addEventListener('click', () => {
    resetDiscountForm();
  });

  rulesList?.addEventListener('click', async (event) => {
    const editRuleBtn = event.target.closest('.edit-rule');
    const deleteRuleBtn = event.target.closest('.delete-rule');
    const card = event.target.closest('.membership-rule-card');
    if (!card) return;

    if (editRuleBtn) {
      setSelectedTier(Number(card.dataset.tierId || selectedTierId));
      if (discountRuleIdField) {
        discountRuleIdField.value = card.dataset.ruleId || '0';
      }
      if (discountTierSelect) {
        discountTierSelect.value = String(selectedTierId);
      }
      if (discountTargetTypeSelect) {
        discountTargetTypeSelect.value = card.dataset.targetType || 'product';
      }
      if (targetSearchInput) {
        targetSearchInput.value = '';
      }
      syncTargetSearchVisibility();
      syncTargetOptions(card.dataset.targetId || '');
      const valueTypeField = discountForm?.querySelector('[name="discount_value_type"]');
      const valueField = discountForm?.querySelector('[name="discount_value"]');
      if (valueTypeField) {
        valueTypeField.value = card.dataset.valueType || 'percentage';
      }
      if (valueField) {
        valueField.value = card.dataset.value || '';
      }
      syncUnits(discountCard || document);
      discountSave.textContent = 'Update Rule';
      discountCard?.scrollIntoView({ behavior: 'smooth', block: 'start' });
      return;
    }

    if (deleteRuleBtn) {
      const confirmation = await showAlert({
        title: 'Delete member discount rule?',
        text: 'This rule will be removed immediately.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Delete',
        cancelButtonText: 'Cancel',
      });
      if (!confirmation?.isConfirmed) return;

      const formData = new FormData();
      formData.set('membership_action', 'delete_discount_rule');
      formData.set('membership_discount_id', card.dataset.ruleId || '0');
      formData.set('discount_tier_id', String(selectedTierId));

      try {
        const payload = await requestJson(formData);
        syncFromPayload(payload);
        resetDiscountForm();
        await showAlert({
          icon: 'success',
          text: payload.message || 'Membership discount rule deleted successfully.',
          confirmButtonColor: '#3b2615',
        });
      } catch (error) {
        await showAlert({
          icon: 'error',
          title: 'Delete failed',
          text: error.message || 'Delete failed.',
          confirmButtonColor: '#3b2615',
        });
      }
    }
  });

  renderCards(tiersState);
  setSelectedTier(selectedTierId);
  syncTargetSearchVisibility();
  syncTargetOptions();
  renderRules();
  syncUnits(document);

  if (window.adminMembershipFlash) {
    showAlert({
      icon: window.adminMembershipFlash.type === 'error' ? 'error' : 'success',
      text: window.adminMembershipFlash.message || '',
      timer: 2200,
      showConfirmButton: false,
    });
  }
});
