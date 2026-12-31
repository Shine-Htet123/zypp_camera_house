const overlay = document.querySelector('[data-modal-overlay]');
const addModal = document.querySelector('[data-modal="add-discount"]');
const openButtons = document.querySelectorAll('[data-modal-open]');
const closeButtons = document.querySelectorAll('[data-modal-close]');
const searchForm = document.querySelector('.discounts-search-form');
const searchInput = document.querySelector('.discounts-toolbar .admin-search-box input');
const searchButton = document.querySelector('.discounts-toolbar .admin-search-submit');
const showAllButton = document.querySelector('.discounts-toolbar .admin-show-all');
const discountRows = Array.from(document.querySelectorAll('.discount-row'));
const discountsPageUrl = window.appPath ? window.appPath('/admin/discounts.php') : window.location.pathname;
const editDiscountBaseUrl = window.appPath ? window.appPath('/admin/apply-discounts.php') : '/admin/apply-discounts.php';

let baseline = [];

const valueTypeSelectors = document.querySelectorAll('.discount-modal .value-type');

const submitDiscountDelete = async (discountId, discountLabel) => {
    if (!discountId || discountId === '0') {
        return;
    }

    let confirmed = false;
    if (window.Swal) {
        const result = await Swal.fire({
            icon: 'warning',
            title: 'Delete discount?',
            text: `${discountLabel} will be permanently removed.`,
            showCancelButton: true,
            confirmButtonText: 'Delete',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#c62828',
        });
        confirmed = !!result.isConfirmed;
    } else {
        confirmed = window.confirm(`Delete ${discountLabel}? This cannot be undone.`);
    }

    if (!confirmed) {
        return;
    }

    const form = document.createElement('form');
    form.method = 'post';
    form.action = discountsPageUrl;
    form.innerHTML = `
        <input type="hidden" name="discount_action" value="delete">
        <input type="hidden" name="discount_id" value="${discountId}">
    `;
    document.body.appendChild(form);
    form.submit();
};

const updateValueSuffix = (modal) => {
    const valueType = modal?.querySelector('.value-type');
    const suffix = modal?.querySelector('.value-suffix');
    const valueInput = modal?.querySelector('input[name="value"]');
    if (!valueType || !suffix) return;

    const isFixed = String(valueType.value).toLowerCase() === 'fixed';
    suffix.textContent = isFixed ? 'MMK' : '%';
    if (valueInput) {
        valueInput.setAttribute('placeholder', isFixed ? '' : '0 - 100');
    }
};

const captureState = (modal) => {
    baseline = Array.from(modal?.querySelectorAll('input, select, textarea') || []).map((field) => ({
        field,
        value: field.type === 'checkbox' ? field.checked : field.value,
    }));
};

const isDirty = () => baseline.some((item) => {
    if (!item.field) return false;
    const current = item.field.type === 'checkbox' ? item.field.checked : item.field.value;
    return current !== item.value;
});

const restoreState = () => {
    baseline.forEach((item) => {
        if (!item.field) return;
        if (item.field.type === 'checkbox') {
            item.field.checked = item.value;
        } else {
            item.field.value = item.value;
        }
    });
};

const closeModals = () => {
    const openModals = document.querySelectorAll('.discount-modal.open');
    if (!overlay || openModals.length === 0) return;

    overlay.classList.remove('open');
    openModals.forEach((modal) => modal.classList.add('closing'));

    window.setTimeout(() => {
        openModals.forEach((modal) => {
            modal.classList.remove('open', 'closing', 'dirty');
            modal.setAttribute('aria-hidden', 'true');
        });
    }, 200);
};

const openModal = (modalId) => {
    if (!overlay) return;
    const modal = document.querySelector(`[data-modal="${modalId}"]`);
    if (!modal) return;

    if (modalId === 'add-discount') {
        modal.querySelector('.discount-form')?.reset();
        modal.querySelector('input[name="discount_id"]').value = '0';
    }

    overlay.classList.add('open');
    modal.classList.add('open');
    modal.classList.remove('closing');
    modal.setAttribute('aria-hidden', 'false');
    updateValueSuffix(modal);
    captureState(modal);
};

openButtons.forEach((button) => {
    button.addEventListener('click', () => openModal(button.dataset.modalOpen));
});

closeButtons.forEach((button) => {
    button.addEventListener('click', closeModals);
});

overlay?.addEventListener('click', (event) => {
    if (event.target === overlay) {
        closeModals();
    }
});

valueTypeSelectors.forEach((select) => {
    select.addEventListener('change', () => {
        updateValueSuffix(select.closest('.discount-modal'));
    });
});

document.querySelectorAll('.discount-modal').forEach((modal) => {
    modal.querySelectorAll('input, select, textarea').forEach((field) => {
        field.addEventListener('input', () => {
            modal.classList.toggle('dirty', isDirty());
        });
        field.addEventListener('change', () => {
            modal.classList.toggle('dirty', isDirty());
        });
    });

    modal.querySelector('.discount-form')?.addEventListener('submit', (event) => {
        const valueType = String(modal.querySelector('.value-type')?.value || '').toLowerCase();
        const rawValue = String(modal.querySelector('input[name="value"]')?.value || '').trim();
        if (valueType === 'percentage' && rawValue !== '' && !Number.isNaN(Number(rawValue)) && Number(rawValue) > 100) {
            event.preventDefault();
            if (window.Swal) {
                Swal.fire({
                    icon: 'warning',
                    text: 'Percentage discounts cannot exceed 100%.',
                });
            }
            return;
        }

        captureState(modal);
        modal.classList.remove('dirty');
    });

    modal.querySelector('.btn-discard')?.addEventListener('click', () => {
        restoreState();
        modal.classList.remove('dirty');
        closeModals();
    });
});

discountRows.forEach((row) => {
    row.addEventListener('click', (event) => {
        if (event.target.closest('[data-table-discount-delete]')) {
            return;
        }

        const rowId = String(row.dataset.rowId || '').trim();
        if (!rowId) {
            return;
        }

        window.location.href = `${editDiscountBaseUrl}?id=${encodeURIComponent(rowId)}`;
    });
});

document.querySelectorAll('[data-table-discount-delete]').forEach((button) => {
    button.addEventListener('click', async (event) => {
        event.preventDefault();
        event.stopPropagation();
        await submitDiscountDelete(
            String(button.dataset.discountId || '').trim(),
            String(button.dataset.discountLabel || '').trim() || 'this discount'
        );
    });
});

const filterToggle = document.querySelector('.btn-filter');
const filterDropdown = document.querySelector('.filter-dropdown');
const filterClear = document.querySelector('.filter-clear');
const filterApply = document.querySelector('.filter-apply');

const applyRowFilters = () => {
    const query = (searchInput?.value || '').trim().toLowerCase();
    const activeStatuses = Array.from(document.querySelectorAll('.filter-group input[type="checkbox"]:checked'))
        .filter((checkbox) => checkbox.closest('.filter-group')?.querySelector('.filter-title')?.textContent?.includes('Status'))
        .map((checkbox) => checkbox.value.toLowerCase());
    const activeTypes = Array.from(document.querySelectorAll('.filter-group input[type="checkbox"]:checked'))
        .filter((checkbox) => checkbox.closest('.filter-group')?.querySelector('.filter-title')?.textContent?.includes('Discount Type'))
        .map((checkbox) => checkbox.value.toLowerCase());
    const activeValueTypes = Array.from(document.querySelectorAll('.filter-group input[type="checkbox"]:checked'))
        .filter((checkbox) => checkbox.closest('.filter-group')?.querySelector('.filter-title')?.textContent?.includes('Value Type'))
        .map((checkbox) => checkbox.value.toLowerCase());

    discountRows.forEach((row) => {
        const matchesQuery = !query
            || (row.dataset.id || '').toLowerCase().includes(query)
            || (row.dataset.title || '').toLowerCase().includes(query);
        const matchesStatus = activeStatuses.length === 0 || activeStatuses.includes((row.dataset.status || '').toLowerCase());
        const matchesType = activeTypes.length === 0 || activeTypes.includes((row.dataset.discountType || '').toLowerCase());
        const matchesValueType = activeValueTypes.length === 0 || activeValueTypes.includes((row.dataset.valueType || '').toLowerCase());

        row.style.display = matchesQuery && matchesStatus && matchesType && matchesValueType ? '' : 'none';
    });
};

const closeFilter = () => {
    if (!filterDropdown || !filterToggle) return;
    filterDropdown.classList.remove('open');
    filterDropdown.setAttribute('aria-hidden', 'true');
    filterToggle.setAttribute('aria-expanded', 'false');
};

filterToggle?.addEventListener('click', (event) => {
    event.stopPropagation();
    const isOpen = filterDropdown?.classList.toggle('open');
    filterDropdown?.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
    filterToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
});

filterClear?.addEventListener('click', () => {
    filterDropdown?.querySelectorAll('input[type="checkbox"]').forEach((checkbox) => {
        checkbox.checked = false;
    });
    applyRowFilters();
});

filterApply?.addEventListener('click', () => {
    applyRowFilters();
    closeFilter();
});

searchForm?.addEventListener('submit', (event) => {
    event.preventDefault();
    applyRowFilters();
});

searchButton?.addEventListener('click', (event) => {
    event.preventDefault();
    applyRowFilters();
});

showAllButton?.addEventListener('click', (event) => {
    event.preventDefault();
    if (searchInput) {
        searchInput.value = '';
    }
    filterDropdown?.querySelectorAll('input[type="checkbox"]').forEach((checkbox) => {
        checkbox.checked = false;
    });
    applyRowFilters();
});

searchInput?.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
        event.preventDefault();
        applyRowFilters();
    }
});

document.addEventListener('click', (event) => {
    if (!filterDropdown || !filterToggle) return;
    if (filterDropdown.contains(event.target) || filterToggle.contains(event.target)) return;
    closeFilter();
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        closeFilter();
        closeModals();
    }
});

document.querySelectorAll('.discount-modal').forEach((modal) => {
    updateValueSuffix(modal);
});

if (window.adminDiscountsFlash && window.Swal) {
    Swal.fire({
        icon: window.adminDiscountsFlash.type === 'error' ? 'error' : 'success',
        text: window.adminDiscountsFlash.message || '',
        timer: 2200,
        showConfirmButton: false,
    });
}

applyRowFilters();
