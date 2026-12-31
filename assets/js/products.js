document.addEventListener('DOMContentLoaded', () => {
  const minRangeInput = document.getElementById('priceMinRange');
  const maxRangeInput = document.getElementById('priceMaxRange');
  const minRangeLabel = document.getElementById('priceMinLabel');
  const maxRangeLabel = document.getElementById('priceMaxLabel');
  const rangeFill = document.querySelector('[data-range-fill]');
  const productCards = Array.from(document.querySelectorAll('.product-card'));
  const pagination = document.querySelector('[data-pagination]');
  const loadingOverlay = document.querySelector('.product-loading');
  const emptyState = document.querySelector('.product-empty-state');
  const detailLinks = document.querySelectorAll('.product-card .btn-add');
  const subCategoryOptions = Array.from(document.querySelectorAll('[data-sub-category-option]'));
  const subCategoryGroup = document.querySelector('[data-sub-category-group]');
  const filterClearButton = document.querySelector('[data-filter-clear]');
  const filterCount = document.querySelector('[data-filter-count]');
  const storageKey = `zypp.shop.filters:${window.location.pathname}${window.location.search}`;
  const restoreFlagKey = 'zypp.shop.restoreFilters';
  const itemsPerPage = 9;
  const MIN_FILTER_LOADING_MS = 200;
  let currentPage = 1;
  let loadingTimer = null;

  const formatMMK = (value) => {
    const number = Number(value) || 0;
    return `${number.toLocaleString()} MMK`;
  };

  const getRangeStep = () => {
    if (!minRangeInput) return 1;
    return Math.max(Number(minRangeInput.step) || 1, 1);
  };

  const syncRangeState = (activeInput = null) => {
    if (!minRangeInput || !maxRangeInput) return;

    const step = getRangeStep();
    const maxLimit = Number(maxRangeInput.max) || 0;
    let minValue = Number(minRangeInput.value) || 0;
    let maxValue = Number(maxRangeInput.value) || 0;

    if (activeInput === minRangeInput && minValue > maxValue - step) {
      minValue = Math.max(0, maxValue - step);
      minRangeInput.value = String(minValue);
    } else if (activeInput === maxRangeInput && maxValue < minValue + step) {
      maxValue = Math.min(maxLimit, minValue + step);
      maxRangeInput.value = String(maxValue);
    } else if (minValue > maxValue) {
      minValue = maxValue;
      minRangeInput.value = String(minValue);
    }

    if (minRangeLabel) {
      minRangeLabel.textContent = formatMMK(minValue);
    }

    if (maxRangeLabel) {
      maxRangeLabel.textContent = formatMMK(maxValue);
    }

    if (rangeFill && maxLimit > 0) {
      const startPercent = (minValue / maxLimit) * 100;
      const endPercent = (maxValue / maxLimit) * 100;
      rangeFill.style.left = `${startPercent}%`;
      rangeFill.style.width = `${Math.max(endPercent - startPercent, 0)}%`;
    }

    if (minRangeInput && maxRangeInput) {
      minRangeInput.style.zIndex = activeInput === minRangeInput ? '3' : '2';
      maxRangeInput.style.zIndex = activeInput === maxRangeInput ? '3' : '2';
    }
  };

  const getSelectedValues = (group) => {
    return Array.from(
      document.querySelectorAll(`input[data-filter-group="${group}"]:checked`)
    ).map((input) => input.value);
  };

  const updateFilterCount = () => {
    if (!filterCount) return;

    const checkedCount = document.querySelectorAll('input[data-filter-group]:checked').length;
    filterCount.textContent = checkedCount === 1 ? '1 selected' : `${checkedCount} selected`;
  };

  const syncSubCategoryVisibility = () => {
    if (subCategoryOptions.length === 0) return;

    const selectedCategories = getSelectedValues('category');
    const selectedCategoryIds = Array.from(
      document.querySelectorAll('input[data-filter-group="category"]:checked')
    ).map((input) => String(input.dataset.categoryId || '').trim()).filter(Boolean);
    const hasCategoryFilter = selectedCategories.length > 0;
    let visibleCount = 0;

    subCategoryOptions.forEach((option) => {
      const parentCategoryIds = String(option.dataset.parentCategoryIds || '')
        .split(',')
        .map((id) => id.trim())
        .filter(Boolean);
      const parentCategories = String(option.dataset.parentCategories || option.dataset.parentCategory || '')
        .split(',')
        .map((category) => category.trim())
        .filter(Boolean);
      const matchesById = parentCategoryIds.some((id) => selectedCategoryIds.includes(id));
      const matchesByName = parentCategories.some((category) => selectedCategories.includes(category));
      const shouldShow = !hasCategoryFilter || matchesById || matchesByName;
      option.classList.toggle('is-hidden', !shouldShow);
      if (shouldShow) {
        visibleCount += 1;
      }

      const input = option.querySelector('input[data-filter-group="sub_category"]');
      if (!shouldShow && input) {
        input.checked = false;
      }
    });

    subCategoryGroup?.classList.toggle('is-empty', visibleCount === 0);
    updateFilterCount();
  };

  const getFilterState = () => ({
    currentPage,
    minPrice: minRangeInput?.value || '',
    maxPrice: maxRangeInput?.value || '',
    filters: Array.from(document.querySelectorAll('input[data-filter-group]')).map((input) => ({
      group: input.dataset.filterGroup || '',
      value: input.value,
      checked: input.checked,
    })),
  });

  const saveFilterState = () => {
    try {
      sessionStorage.setItem(storageKey, JSON.stringify(getFilterState()));
    } catch (_) {
      // Ignore storage failures; filtering still works without restoration.
    }
  };

  const restoreFilterState = () => {
    let state = null;
    try {
      state = JSON.parse(sessionStorage.getItem(storageKey) || 'null');
    } catch (_) {
      state = null;
    }

    if (!state || typeof state !== 'object') return false;

    const checkedMap = new Map((Array.isArray(state.filters) ? state.filters : []).map((item) => [
      `${item.group || ''}\u0000${item.value || ''}`,
      Boolean(item.checked),
    ]));

    document.querySelectorAll('input[data-filter-group]').forEach((input) => {
      const key = `${input.dataset.filterGroup || ''}\u0000${input.value}`;
      input.checked = checkedMap.get(key) || false;
    });

    if (minRangeInput && state.minPrice !== undefined) {
      minRangeInput.value = state.minPrice;
    }
    if (maxRangeInput && state.maxPrice !== undefined) {
      maxRangeInput.value = state.maxPrice;
    }
    currentPage = Math.max(1, Number(state.currentPage) || 1);
    syncSubCategoryVisibility();
    syncRangeState();
    return true;
  };

  const shouldRestoreFilterState = () => {
    const navigationEntry = performance.getEntriesByType?.('navigation')?.[0];
    return sessionStorage.getItem(restoreFlagKey) === '1'
      || navigationEntry?.type === 'back_forward';
  };

  const getFilteredCards = () => {
    const selectedCategories = getSelectedValues('category');
    const selectedBrands = getSelectedValues('brand');
    const selectedSubCategories = getSelectedValues('sub_category');
    const selectedOptions = getSelectedValues('option');
    const selectedAvailability = getSelectedValues('availability');
    const minPrice = minRangeInput ? Number(minRangeInput.value) : 0;
    const maxPrice = maxRangeInput ? Number(maxRangeInput.value) : Number.POSITIVE_INFINITY;

    return productCards.filter((card) => {
      const category = card.dataset.category || '';
      const brand = card.dataset.brand || '';
      const subCategory = card.dataset.subCategory || '';
      const availability = card.dataset.availability || '';
      const tags = (card.dataset.tags || '').split(',').map((tag) => tag.trim());
      const price = Number(card.dataset.price || '0');

      const matchCategory =
        selectedCategories.length === 0 || selectedCategories.includes(category);
      const matchBrand =
        selectedBrands.length === 0 || selectedBrands.includes(brand);
      const matchSubCategory =
        selectedSubCategories.length === 0 || selectedSubCategories.includes(subCategory);
      const matchAvailability =
        selectedAvailability.length === 0 || selectedAvailability.includes(availability);
      const matchOptions =
        selectedOptions.length === 0 || selectedOptions.some((opt) => tags.includes(opt));
      const matchPrice = price >= minPrice && price <= maxPrice;

      return matchCategory && matchBrand && matchSubCategory && matchAvailability && matchOptions && matchPrice;
    });
  };

  const renderPagination = (totalItems) => {
    if (!pagination) return;

    if (totalItems <= 0) {
      pagination.innerHTML = '';
      pagination.hidden = true;
      return;
    }

    pagination.hidden = false;
    const totalPages = Math.max(1, Math.ceil(totalItems / itemsPerPage));
    if (currentPage > totalPages) currentPage = 1;

    const getPaginationItems = () => {
      if (totalPages <= 7) {
        return Array.from({ length: totalPages }, (_, index) => ({
          type: 'page',
          page: index + 1,
        }));
      }

      const windowSize = 5;
      const windowStartInitial = Math.max(2, currentPage - 2);
      let windowEnd = Math.min(totalPages - 1, windowStartInitial + windowSize - 1);
      const windowStart = Math.max(2, windowEnd - windowSize + 1);
      windowEnd = Math.min(totalPages - 1, windowStart + windowSize - 1);

      const items = [{ type: 'page', page: 1 }];
      if (windowStart > 2) {
        items.push({ type: 'ellipsis' });
      }

      for (let page = windowStart; page <= windowEnd; page += 1) {
        items.push({ type: 'page', page });
      }

      if (windowEnd < totalPages - 1) {
        items.push({ type: 'ellipsis' });
      }
      items.push({ type: 'page', page: totalPages });

      return items;
    };

    const buttons = [];
    buttons.push(
      `<button class="page-btn" type="button" data-page="prev" ${
        currentPage === 1 ? 'disabled' : ''
      }><i class="fa-solid fa-chevron-left"></i></button>`
    );

    getPaginationItems().forEach((item) => {
      if (item.type === 'ellipsis') {
        buttons.push('<span class="page-ellipsis" aria-hidden="true">&hellip;</span>');
        return;
      }

      buttons.push(
        `<button class="page-btn${item.page === currentPage ? ' active' : ''}" type="button" data-page="${item.page}">${item.page}</button>`
      );
    });

    buttons.push(
      `<button class="page-btn" type="button" data-page="next" ${
        currentPage === totalPages ? 'disabled' : ''
      }><i class="fa-solid fa-chevron-right"></i></button>`
    );

    pagination.innerHTML = buttons.join('');
  };

  const applyFiltersCore = () => {
    const filtered = getFilteredCards();
    const totalItems = filtered.length;
    const totalPages = Math.max(1, Math.ceil(totalItems / itemsPerPage));

    if (currentPage > totalPages) currentPage = 1;

    const start = (currentPage - 1) * itemsPerPage;
    const end = start + itemsPerPage;

    productCards.forEach((card) => {
      card.style.display = 'none';
    });

    const visibleCards = filtered.slice(start, end);
    visibleCards.forEach((card) => {
      card.style.display = 'flex';
    });

    if (emptyState) {
      emptyState.hidden = visibleCards.length > 0;
    }

    updateFilterCount();
    renderPagination(totalItems);
    saveFilterState();
  };

  const applyWithLoading = () => {
    if (loadingOverlay) {
      loadingOverlay.classList.add('active');
    }
    if (loadingTimer) {
      clearTimeout(loadingTimer);
    }
    loadingTimer = setTimeout(() => {
      applyFiltersCore();
      if (loadingOverlay) {
        loadingOverlay.classList.remove('active');
      }
    }, MIN_FILTER_LOADING_MS);
  };

  syncRangeState();
  syncSubCategoryVisibility();

  if (shouldRestoreFilterState()) {
    restoreFilterState();
    sessionStorage.removeItem(restoreFlagKey);
  }

  [minRangeInput, maxRangeInput].forEach((rangeInput) => {
    rangeInput?.addEventListener('input', () => {
      syncRangeState(rangeInput);
      applyWithLoading();
    });

    rangeInput?.addEventListener('mousedown', () => {
      syncRangeState(rangeInput);
    });

    rangeInput?.addEventListener('touchstart', () => {
      syncRangeState(rangeInput);
    }, { passive: true });
  });

  document.querySelectorAll('input[data-filter-group]').forEach((input) => {
    input.addEventListener('change', () => {
      if (input.dataset.filterGroup === 'category') {
        syncSubCategoryVisibility();
      }
      updateFilterCount();
      currentPage = 1;
      applyWithLoading();
    });
  });

  filterClearButton?.addEventListener('click', () => {
    document.querySelectorAll('input[data-filter-group]').forEach((input) => {
      input.checked = false;
    });

    if (minRangeInput) {
      minRangeInput.value = minRangeInput.min || '0';
    }
    if (maxRangeInput) {
      maxRangeInput.value = maxRangeInput.max || '0';
    }

    currentPage = 1;
    syncSubCategoryVisibility();
    syncRangeState();
    updateFilterCount();
    applyWithLoading();
  });

  pagination?.addEventListener('click', (event) => {
    const btn = event.target.closest('.page-btn');
    if (!btn || btn.disabled) return;
    const page = btn.dataset.page;
    if (page === 'prev') {
      currentPage = Math.max(1, currentPage - 1);
    } else if (page === 'next') {
      const totalItems = getFilteredCards().length;
      const totalPages = Math.max(1, Math.ceil(totalItems / itemsPerPage));
      currentPage = Math.min(totalPages, currentPage + 1);
    } else {
      currentPage = Number(page) || 1;
    }
    applyWithLoading();
  });

  detailLinks.forEach((link) => {
    link.addEventListener('click', () => {
      saveFilterState();
      sessionStorage.setItem(restoreFlagKey, '1');
    });
  });

  window.addEventListener('pagehide', saveFilterState);
  window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    if (restoreFilterState()) {
      applyFiltersCore();
    }
    sessionStorage.removeItem(restoreFlagKey);
  });

  applyFiltersCore();
});
