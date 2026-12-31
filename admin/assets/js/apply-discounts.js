const tabs = document.querySelectorAll('.apply-tab');
const panes = document.querySelectorAll('.apply-pane');
const footerBar = document.querySelector('.apply-footer');
const footerDiscard = footerBar?.querySelector('.btn-discard');
const form = document.querySelector('[data-discount-editor-form]');
const productSearchInput = document.querySelector('[data-product-search]');
const productSearchButton = document.querySelector('.apply-search .btn-search');
const discountTypeSelect = document.querySelector('[data-discount-type-select]');
const valueTypeSelect = document.querySelector('[data-value-type-select]');
const valueSuffix = document.querySelector('[data-value-suffix]');
const valueInput = document.querySelector('input[name="value"]');
const applyTargetsSection = document.querySelector('[data-apply-targets-section]');
const bundleNote = document.querySelector('[data-bundle-note]');

let baseline = [];

const trackedFields = () => Array.from(form?.querySelectorAll('input[name], select[name], textarea[name]') || []);

const updateValueSuffix = () => {
    if (!valueTypeSelect || !valueSuffix) return;
    const isFixed = String(valueTypeSelect.value || '').toLowerCase() === 'fixed';
    valueSuffix.textContent = isFixed ? 'MMK' : '%';
    if (valueInput) {
        valueInput.setAttribute('placeholder', isFixed ? '' : '0 - 100');
    }
};

const syncTargetVisibility = () => {
    const isBundle = String(discountTypeSelect?.value || '').toLowerCase() === 'bundle';
    if (applyTargetsSection) {
        applyTargetsSection.hidden = isBundle;
    }
    if (bundleNote) {
        bundleNote.hidden = !isBundle;
    }
};

const captureState = () => {
    baseline = trackedFields().map((field) => ({
        field,
        value: field.type === 'checkbox' ? field.checked : field.value,
    }));
};

const updateSelectAllState = (pane) => {
    const selectAll = pane?.querySelector('[data-select-all]');
    if (!selectAll) return;
    const items = Array.from(pane.querySelectorAll('.apply-card input[type="checkbox"]'));
    if (items.length === 0) {
        selectAll.checked = false;
        return;
    }
    selectAll.checked = items.every((item) => item.checked);
};

const updateGroupState = (groupRow) => {
    const groupCheckbox = groupRow?.querySelector('.group-check input[type="checkbox"]');
    const items = Array.from(groupRow?.querySelectorAll('.apply-card input[type="checkbox"]') || []);
    if (!groupCheckbox || items.length === 0) return;
    groupCheckbox.checked = items.every((item) => item.checked);
};

const setFooterVisible = (visible) => {
    if (!footerBar) return;
    footerBar.classList.toggle('visible', visible);
};

const hasChanges = () => baseline.some((item) => {
    if (!item.field) return false;
    const current = item.field.type === 'checkbox' ? item.field.checked : item.field.value;
    return current !== item.value;
});

const syncFooterState = () => {
    setFooterVisible(hasChanges());
};

const restoreState = () => {
    baseline.forEach(({ field, value }) => {
        if (!field) return;
        if (field.type === 'checkbox') {
            field.checked = value;
        } else {
            field.value = value;
        }
    });

    document.querySelectorAll('.apply-card input[type="checkbox"]').forEach((checkbox) => {
        checkbox.closest('.apply-card')?.classList.toggle('selected', checkbox.checked);
    });
    panes.forEach((pane) => updateSelectAllState(pane));
    document.querySelectorAll('.group-row').forEach((row) => updateGroupState(row));
    updateValueSuffix();
    syncTargetVisibility();
};

const applyProductSearch = () => {
    const pane = document.getElementById('apply-product');
    if (!pane) return;
    const query = (productSearchInput?.value || '').trim().toLowerCase();
    pane.querySelectorAll('.apply-card[data-search]').forEach((card) => {
        const haystack = card.dataset.search || '';
        card.style.display = query === '' || haystack.includes(query) ? '' : 'none';
    });
};

tabs.forEach((tab) => {
    tab.addEventListener('click', () => {
        tabs.forEach((btn) => btn.classList.remove('active'));
        panes.forEach((pane) => pane.classList.remove('active'));
        tab.classList.add('active');
        document.getElementById(tab.dataset.target)?.classList.add('active');
    });
});

document.querySelectorAll('[data-select-all]').forEach((checkbox) => {
    checkbox.addEventListener('change', () => {
        const pane = document.getElementById(checkbox.dataset.selectAll || '');
        if (!pane) return;
        pane.querySelectorAll('.apply-card input[type="checkbox"]').forEach((item) => {
            item.checked = checkbox.checked;
            item.closest('.apply-card')?.classList.toggle('selected', checkbox.checked);
        });
        pane.querySelectorAll('.group-row').forEach((row) => updateGroupState(row));
        syncFooterState();
    });
});

document.querySelectorAll('.apply-card input[type="checkbox"]').forEach((checkbox) => {
    checkbox.addEventListener('change', () => {
        checkbox.closest('.apply-card')?.classList.toggle('selected', checkbox.checked);
        const pane = checkbox.closest('.apply-pane');
        if (pane) updateSelectAllState(pane);
        const groupRow = checkbox.closest('.group-row');
        if (groupRow) updateGroupState(groupRow);
        syncFooterState();
    });
});

document.querySelectorAll('.group-toggle').forEach((toggle) => {
    toggle.addEventListener('click', () => {
        toggle.closest('.group-row')?.classList.toggle('open');
    });
});

document.querySelectorAll('.group-check input[type="checkbox"]').forEach((checkbox) => {
    checkbox.addEventListener('change', () => {
        const row = checkbox.closest('.group-row');
        if (!row) return;
        row.querySelectorAll('.apply-card input[type="checkbox"]').forEach((item) => {
            item.checked = checkbox.checked;
            item.closest('.apply-card')?.classList.toggle('selected', checkbox.checked);
        });
        updateSelectAllState(row.closest('.apply-pane'));
        syncFooterState();
    });
});

trackedFields().forEach((field) => {
    const eventName = field.type === 'checkbox' ? 'change' : 'input';
    field.addEventListener(eventName, () => {
        syncFooterState();
    });
    if (eventName !== 'change') {
        field.addEventListener('change', () => {
            syncFooterState();
        });
    }
});

discountTypeSelect?.addEventListener('change', () => {
    syncTargetVisibility();
});

valueTypeSelect?.addEventListener('change', () => {
    updateValueSuffix();
});

form?.addEventListener('submit', (event) => {
    const currentValueType = String(valueTypeSelect?.value || '').toLowerCase();
    const rawValue = String(valueInput?.value || '').trim();
    if (currentValueType === 'percentage' && rawValue !== '' && !Number.isNaN(Number(rawValue)) && Number(rawValue) > 100) {
        event.preventDefault();
        if (window.Swal) {
            Swal.fire({
                icon: 'warning',
                text: 'Percentage discounts cannot exceed 100%.',
            });
        }
        return;
    }

    captureState();
    setFooterVisible(false);
});

footerDiscard?.addEventListener('click', () => {
    restoreState();
    syncFooterState();
});

productSearchButton?.addEventListener('click', applyProductSearch);
productSearchInput?.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
        event.preventDefault();
        applyProductSearch();
    }
});

panes.forEach((pane) => updateSelectAllState(pane));
document.querySelectorAll('.group-row').forEach((row) => updateGroupState(row));
updateValueSuffix();
syncTargetVisibility();
captureState();

if (window.adminApplyDiscountsFlash && window.Swal) {
    Swal.fire({
        icon: window.adminApplyDiscountsFlash.type === 'error' ? 'error' : 'success',
        text: window.adminApplyDiscountsFlash.message || '',
        timer: 2200,
        showConfirmButton: false,
    });
}
