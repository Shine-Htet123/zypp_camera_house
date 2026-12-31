document.addEventListener('DOMContentLoaded', () => {
  const productForm = document.querySelector('.product-form');
  const formFooter = document.querySelector('.form-footer');
  const specInput = document.getElementById('specInput');
  const specAdd = document.getElementById('specAdd');
  const specList = document.getElementById('specList');
  const colorInput = document.getElementById('colorInput');
  const colorAdd = document.getElementById('colorAdd');
  const colorList = document.getElementById('colorList');
  const sizeInput = document.getElementById('sizeInput');
  const sizeAdd = document.getElementById('sizeAdd');
  const sizeList = document.getElementById('sizeList');
  const previews = document.getElementById('imagePreviews');
  const uploadTile = document.getElementById('addUploadTile');
  const uploadInput = document.getElementById('addImagesInput');
  const discardBtn = document.querySelector('.btn-footer.discard');
  const primaryImageIndex = document.getElementById('primaryImageIndex');
  const categorySelect = productForm?.querySelector('select[name="category"]');
  const subCategorySelect = productForm?.querySelector('select[name="subcategory"]');
  const compatibleProductsField = document.getElementById('compatibleProductsField');
  const compatibleProductSearch = document.getElementById('compatibleProductSearch');
  const compatibleProductList = document.getElementById('compatibleProductList');
  const compatibleProductSearchEmpty = document.getElementById('compatibleProductSearchEmpty');
  const accessoriesCategoryId = String(productForm?.dataset.accessoriesCategoryId || '');
  const maxImages = 5;
  let imageFiles = new DataTransfer();
  let selectedImageIndex = 0;
  let baselineState = '';
  let baselineCaptureFrame = 0;
  let baselineLocked = false;

  const ensureSweetAlert = (() => {
    let loader = null;

    const waitForSwal = (timeoutMs = 1800) => new Promise((resolve) => {
      const startedAt = Date.now();
      const tick = () => {
        if (window.Swal && typeof window.Swal.fire === 'function') {
          resolve(window.Swal);
          return;
        }

        if (Date.now() - startedAt >= timeoutMs) {
          resolve(null);
          return;
        }

        window.setTimeout(tick, 50);
      };

      tick();
    });

    const injectScript = (src) => new Promise((resolve, reject) => {
      const script = document.createElement('script');
      script.src = src;
      script.async = true;
      script.onload = () => resolve();
      script.onerror = () => reject(new Error(`Failed to load ${src}`));
      document.head.appendChild(script);
    });

    return async () => {
      if (window.Swal && typeof window.Swal.fire === 'function') {
        return window.Swal;
      }

      if (!loader) {
        loader = (async () => {
          const existing = await waitForSwal(600);
          if (existing) {
            return existing;
          }

          const sources = [
            'https://cdn.jsdelivr.net/npm/sweetalert2@11',
            'https://cdnjs.cloudflare.com/ajax/libs/limonte-sweetalert2/11.10.8/sweetalert2.all.min.js',
          ];

          for (const src of sources) {
            try {
              await injectScript(src);
              const loaded = await waitForSwal(1200);
              if (loaded) {
                return loaded;
              }
            } catch (_) {
              // Try the next CDN source.
            }
          }

          return null;
        })();
      }

      return loader;
    };
  })();

  const showAlert = async (options) => {
    const swal = await ensureSweetAlert();
    if (swal && typeof swal.fire === 'function') {
      return swal.fire(options);
    }

    const message = options?.text || options?.title || 'Done.';
    window.alert(message);
    return null;
  };

  const showWarning = (message) => {
    showAlert({
      icon: 'warning',
      text: message,
      confirmButtonColor: '#3b2615',
    });
  };

  const validateForm = () => {
    const name = productForm?.querySelector('input[name="name"]')?.value.trim() || '';
    const description = productForm?.querySelector('textarea[name="description"]')?.value.trim() || '';
    const brand = productForm?.querySelector('select[name="brand"]')?.value || '';
    const category = productForm?.querySelector('select[name="category"]')?.value || '';
    const price = productForm?.querySelector('input[name="price"]')?.value.trim() || '';
    const stock = productForm?.querySelector('input[name="stock"]')?.value.trim() || '';

    if (!name) return 'Product name is required.';
    if (!brand) return 'Please select a brand.';
    if (!price) return 'Product price is required.';
    if (Number.isNaN(Number(price)) || Number(price) < 0) return 'Product price must be a valid non-negative number.';
    if (!description) return 'Product description is required.';
    if (!stock) return 'Product stock is required.';
    if (!Number.isInteger(Number(stock)) || Number(stock) < 0) return 'Product stock must be a valid non-negative integer.';
    if (!category) return 'Please select a category.';
    if (category === accessoriesCategoryId) {
      const compatibleSelections = Array.from(
        compatibleProductsField?.querySelectorAll('input[name="compatible_product_ids[]"]:checked:not(:disabled)') || []
      );
      if (compatibleSelections.length === 0) return 'Please select at least one compatible product for this accessory.';
    }
    if (imageFiles.files.length === 0) return 'Please upload at least one product image.';

    return '';
  };

  const serializeForm = () => {
    if (!productForm) return '';

    return JSON.stringify(Array.from(new FormData(productForm).entries()).map(([key, value]) => ([
      key,
      value instanceof File
        ? {
            name: value.name,
            size: value.size,
            type: value.type,
            lastModified: value.lastModified,
          }
        : value,
    ])));
  };

  const syncDirtyState = () => {
    const currentState = serializeForm();
    if (!baselineLocked) {
      baselineState = currentState;
      formFooter?.classList.remove('is-visible');
      return;
    }

    const isDirty = currentState !== baselineState;
    formFooter?.classList.toggle('is-visible', isDirty);
  };

  const captureFormState = () => {
    baselineLocked = false;
    baselineState = serializeForm();
    syncDirtyState();
  };

  const captureSettledFormState = () => {
    captureFormState();

    if (baselineCaptureFrame) {
      window.cancelAnimationFrame(baselineCaptureFrame);
    }

    baselineCaptureFrame = window.requestAnimationFrame(() => {
      baselineCaptureFrame = 0;
      syncSubCategories();
      syncCompatibleProducts();
      captureFormState();
    });
  };

  const lockBaseline = () => {
    if (baselineLocked || !productForm) return;
    baselineState = serializeForm();
    baselineLocked = true;
  };

  const normalizeSearchValue = (value) => String(value || '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, ' ')
    .trim();

  const compatibleOptionLabels = () => Array.from(compatibleProductList?.querySelectorAll('.accessory-option') || []);

  const syncCompatibleProductSearch = () => {
    const query = normalizeSearchValue(compatibleProductSearch?.value || '');
    const queryTokens = query === '' ? [] : query.split(/\s+/).filter(Boolean);
    let visibleCount = 0;

    compatibleOptionLabels().forEach((label) => {
      const searchText = normalizeSearchValue(
        label.dataset.searchText
          || label.textContent
          || ''
      );
      const matches = queryTokens.length === 0 || queryTokens.every((token) => searchText.includes(token));
      label.hidden = !matches;
      label.style.display = matches ? '' : 'none';
      if (matches) {
        visibleCount += 1;
      }
    });

    if (compatibleProductSearchEmpty) {
      compatibleProductSearchEmpty.classList.toggle('is-hidden', visibleCount > 0 || queryTokens.length === 0);
    }
  };

  const syncCompatibleProducts = () => {
    const isAccessoryCategory = Boolean(accessoriesCategoryId) && categorySelect?.value === accessoriesCategoryId;

    if (compatibleProductsField) {
      compatibleProductsField.hidden = !isAccessoryCategory;
      compatibleProductsField.classList.toggle('is-hidden', !isAccessoryCategory);
    }

    if (compatibleProductSearch) {
      compatibleProductSearch.disabled = !isAccessoryCategory;
    }

    compatibleOptionLabels().forEach((label) => {
      const checkbox = label.querySelector('input[name="compatible_product_ids[]"]');
      if (checkbox) {
        checkbox.disabled = !isAccessoryCategory;
      }
    });

    syncCompatibleProductSearch();
  };

  const syncSubCategories = () => {
    if (!categorySelect || !subCategorySelect) return;
    const categoryId = categorySelect.value;
    const options = Array.from(subCategorySelect.options);
    options.forEach((option, index) => {
      if (index === 0) return;
      const categoryIds = String(option.dataset.categoryIds || option.dataset.categoryId || '')
        .split(',')
        .map((id) => id.trim())
        .filter(Boolean);
      const visible = !categoryId || categoryIds.includes(categoryId);
      option.hidden = !visible;
    });

    if (subCategorySelect.selectedOptions[0] && subCategorySelect.selectedOptions[0].hidden) {
      subCategorySelect.value = '';
    }
  };

  const buildListItem = (value, inputName, editLabel) => {
    const li = document.createElement('li');
    li.className = 'spec-item';
    li.draggable = true;
    li.innerHTML = `
      <button type="button" class="spec-drag-handle" aria-label="Drag ${editLabel}"><i class="fa-solid fa-grip-vertical"></i></button>
      <span class="spec-dot"></span>
      <span class="spec-text"></span>
      <input type="hidden" name="${inputName}">
      <span class="spec-actions">
        <button type="button" class="icon-btn edit" aria-label="Edit ${editLabel}"><i class="fa-regular fa-pen-to-square"></i></button>
        <button type="button" class="icon-btn delete" aria-label="Delete ${editLabel}"><i class="fa-regular fa-trash-can"></i></button>
      </span>
    `;
    li.querySelector('.spec-text').textContent = value;
    li.querySelector(`input[name="${inputName}"]`).value = value;
    return li;
  };

  const addListValue = (input, list, inputName, label) => {
    const value = (input?.value || '').trim();
    if (!value || !list) return;
    list.appendChild(buildListItem(value, inputName, label));
    input.value = '';
    syncDirtyState();
  };

  const startInlineEdit = (item) => {
    if (!item || item.classList.contains('editing')) return;
    const text = item.querySelector('.spec-text');
    const hidden = item.querySelector('input[type="hidden"]');
    if (!text || !hidden) return;

    const input = document.createElement('input');
    input.type = 'text';
    input.className = 'spec-edit-input';
    input.value = text.textContent.trim();
    item.classList.add('editing');
    item.insertBefore(input, item.querySelector('.spec-actions'));
    input.focus();

    const finish = (save) => {
      if (save) {
        const next = input.value.trim();
        if (!next) {
          item.remove();
        } else {
          text.textContent = next;
          hidden.value = next;
        }
      }
      item.classList.remove('editing');
      input.remove();
    };

    input.addEventListener('keydown', (evt) => {
      if (evt.key === 'Enter') {
        evt.preventDefault();
        finish(true);
      }
      if (evt.key === 'Escape') {
        evt.preventDefault();
        finish(false);
      }
    });

    input.addEventListener('blur', () => finish(true));
    input.addEventListener('input', syncDirtyState);
  };

  const enableListSorting = (list) => {
    if (!list) return;
    let draggedItem = null;

    list.addEventListener('dragstart', (event) => {
      const item = event.target.closest('.spec-item');
      if (!item || !list.contains(item)) return;
      draggedItem = item;
      item.classList.add('is-dragging');
      event.dataTransfer.effectAllowed = 'move';
      event.dataTransfer.setData('text/plain', item.querySelector('input[type="hidden"]')?.value || '');
    });

    list.addEventListener('dragover', (event) => {
      if (!draggedItem) return;
      event.preventDefault();
      const targetItem = event.target.closest('.spec-item');
      if (!targetItem || targetItem === draggedItem || targetItem.parentElement !== list) return;
      const targetRect = targetItem.getBoundingClientRect();
      const insertAfter = event.clientY > targetRect.top + targetRect.height / 2;
      list.insertBefore(draggedItem, insertAfter ? targetItem.nextSibling : targetItem);
    });

    list.addEventListener('dragend', () => {
      if (!draggedItem) return;
      draggedItem.classList.remove('is-dragging');
      draggedItem = null;
      syncDirtyState();
    });
  };

  const syncFilesToInput = () => {
    if (uploadInput) {
      uploadInput.files = imageFiles.files;
    }
  };

  const updateActiveSelection = (index) => {
    selectedImageIndex = Math.max(0, index);
    previews?.querySelectorAll('.image-tile').forEach((tile, tileIndex) => {
      tile.classList.toggle('active', !tile.classList.contains('upload-tile') && tileIndex === selectedImageIndex);
    });
  };

  const updatePrimarySelection = (index) => {
    if (primaryImageIndex) {
      primaryImageIndex.value = String(index);
    }

    previews?.querySelectorAll('.image-tile').forEach((tile, tileIndex) => {
      const radio = tile.querySelector('.primary-radio input');
      if (radio) radio.checked = !tile.classList.contains('upload-tile') && tileIndex === index;
    });
  };

  const refreshTiles = () => {
    if (!previews || !uploadTile) return;

    previews.querySelectorAll('.image-tile:not(.upload-tile)').forEach((tile) => tile.remove());
    Array.from(imageFiles.files).forEach((file, index) => {
      const tile = document.createElement('div');
      tile.className = 'image-tile';
      tile.dataset.fileIndex = String(index);
      tile.innerHTML = `
        <img alt="Product image">
        <div class="image-tools">
          <button type="button" class="icon-btn reupload" title="Reupload">
            <i class="fa-solid fa-upload"></i>
          </button>
          <label class="primary-radio" title="Set primary">
            <input type="radio" name="primary_preview">
            <span></span>
          </label>
          <button type="button" class="icon-btn delete" title="Delete">
            <i class="fa-regular fa-trash-can"></i>
          </button>
        </div>
      `;
      tile.querySelector('img').src = URL.createObjectURL(file);
      previews.insertBefore(tile, uploadTile);
    });

    uploadTile.style.display = imageFiles.files.length >= maxImages ? 'none' : 'grid';
    if (imageFiles.files.length === 0) {
      if (primaryImageIndex) primaryImageIndex.value = '0';
      selectedImageIndex = 0;
      return;
    }

    const primaryIndex = Math.min(Number(primaryImageIndex?.value || '0'), Math.max(imageFiles.files.length - 1, 0));
    updateActiveSelection(Math.min(selectedImageIndex, imageFiles.files.length - 1));
    updatePrimarySelection(primaryIndex);
  };

  const resetDynamicLists = () => {
    [specList, colorList, sizeList].forEach((list) => {
      if (list) {
        list.innerHTML = '';
      }
    });
  };

  const resetImageState = () => {
    imageFiles = new DataTransfer();
    selectedImageIndex = 0;

    if (uploadInput) {
      uploadInput.value = '';
      delete uploadInput.dataset.replaceIndex;
    }

    if (primaryImageIndex) {
      primaryImageIndex.value = '0';
    }

    syncFilesToInput();
    refreshTiles();
  };

  const resetProductForm = () => {
    productForm?.reset();
    resetDynamicLists();
    resetImageState();
    syncSubCategories();
    syncCompatibleProducts();
    captureSettledFormState();
  };

  const submitProductForm = async () => {
    if (!productForm) return;

    const formData = new FormData(productForm);
    window.AdminLoading?.show('Saving product...');
    let loaderVisible = true;

    try {
      const response = await fetch(productForm.action, {
        method: 'POST',
        body: formData,
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          Accept: 'application/json',
        },
      });

      const result = await response.json().catch(() => null);
      if (!response.ok || !result?.success) {
        throw new Error(result?.message || 'Failed to save product.');
      }

      resetProductForm();
      window.AdminLoading?.reset?.();
      loaderVisible = false;
      await showAlert({
        icon: 'success',
        text: result.message || 'Product added successfully.',
        confirmButtonColor: '#3b2615',
      });
      window.location.href = result.products_url || 'products.php';
    } catch (error) {
      window.AdminLoading?.reset?.();
      loaderVisible = false;
      await showAlert({
        icon: 'error',
        title: 'Save failed',
        text: error.message || 'Failed to save product.',
        confirmButtonColor: '#3b2615',
      });
    } finally {
      if (loaderVisible) {
        window.AdminLoading?.reset?.();
      }
    }
  };

  if (productForm) {
    productForm.addEventListener('pointerdown', lockBaseline);
    productForm.addEventListener('focusin', lockBaseline);
    productForm.addEventListener('keydown', (event) => {
      if (event.key === 'Tab' || event.altKey || event.ctrlKey || event.metaKey) return;
      lockBaseline();
    });
    productForm.addEventListener('input', (event) => {
      if (event.target?.classList?.contains('spec-edit-input')) return;
      syncDirtyState();
    });
    productForm.addEventListener('change', syncDirtyState);
    productForm.addEventListener('submit', async (event) => {
      const message = validateForm();
      event.preventDefault();

      if (message) {
        showWarning(message);
        return;
      }

      await submitProductForm();
    });
  }

  [
    { input: specInput, button: specAdd, list: specList, name: 'spec_names[]', label: 'specification' },
    { input: colorInput, button: colorAdd, list: colorList, name: 'color_names[]', label: 'color' },
    { input: sizeInput, button: sizeAdd, list: sizeList, name: 'size_names[]', label: 'size' },
  ].forEach(({ input, button, list, name, label }) => {
    enableListSorting(list);

    if (button && input) {
      button.addEventListener('click', () => addListValue(input, list, name, label));
      input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
          e.preventDefault();
          addListValue(input, list, name, label);
        }
      });
    }

    list?.addEventListener('click', (e) => {
      const deleteBtn = e.target.closest('.icon-btn.delete');
      if (deleteBtn) {
        deleteBtn.closest('.spec-item')?.remove();
        syncDirtyState();
        return;
      }

      const editBtn = e.target.closest('.icon-btn.edit');
      if (editBtn) {
        startInlineEdit(editBtn.closest('.spec-item'));
      }
    });
  });

  uploadTile?.addEventListener('click', () => uploadInput?.click());

  uploadInput?.addEventListener('change', () => {
    const replaceIndex = uploadInput.dataset.replaceIndex !== undefined ? Number(uploadInput.dataset.replaceIndex) : -1;
    const incomingFiles = Array.from(uploadInput.files || []);

    if (replaceIndex >= 0 && incomingFiles[0]) {
      const next = new DataTransfer();
      Array.from(imageFiles.files).forEach((file, index) => {
        next.items.add(index === replaceIndex ? incomingFiles[0] : file);
      });
      imageFiles = next;
      updateActiveSelection(replaceIndex);
    } else {
      incomingFiles.forEach((file) => {
        if (imageFiles.files.length < maxImages) {
          imageFiles.items.add(file);
        }
      });
      if (imageFiles.files.length > 0 && !Number.isFinite(selectedImageIndex)) {
        selectedImageIndex = 0;
      }
    }

    delete uploadInput.dataset.replaceIndex;
    syncFilesToInput();
    refreshTiles();
    syncDirtyState();
  });

  previews?.addEventListener('click', (e) => {
    const tile = e.target.closest('.image-tile');
    if (!tile || tile.classList.contains('upload-tile')) return;
    const index = Number(tile.dataset.fileIndex || '0');

    if (e.target.closest('.icon-btn.delete')) {
      const next = new DataTransfer();
      Array.from(imageFiles.files).forEach((file, fileIndex) => {
        if (fileIndex !== index) next.items.add(file);
      });
      imageFiles = next;
      syncFilesToInput();
      const currentPrimary = Number(primaryImageIndex?.value || '0');
      if (currentPrimary === index) {
        updatePrimarySelection(Math.max(Math.min(index, imageFiles.files.length - 1), 0));
      } else if (currentPrimary > index) {
        updatePrimarySelection(currentPrimary - 1);
      }
      selectedImageIndex = Math.max(Math.min(selectedImageIndex, imageFiles.files.length - 1), 0);
      refreshTiles();
      syncDirtyState();
      return;
    }

    if (e.target.closest('.icon-btn.reupload')) {
      uploadInput.dataset.replaceIndex = String(index);
      uploadInput?.click();
      return;
    }

    if (e.target.closest('.primary-radio')) {
      updatePrimarySelection(index);
      updateActiveSelection(index);
      syncDirtyState();
      return;
    }

    updateActiveSelection(index);
  });

  categorySelect?.addEventListener('change', syncSubCategories);
  categorySelect?.addEventListener('change', syncCompatibleProducts);
  ['input', 'keyup', 'search', 'change'].forEach((eventName) => {
    compatibleProductSearch?.addEventListener(eventName, syncCompatibleProductSearch);
  });
  syncSubCategories();
  syncCompatibleProducts();

  discardBtn?.addEventListener('click', () => {
    resetProductForm();
  });

  captureSettledFormState();

  window.addEventListener('pageshow', captureSettledFormState);

  if (window.adminProductAddFlash && window.adminProductAddFlash.type === 'error' && window.Swal) {
    Swal.fire({
      icon: 'error',
      text: window.adminProductAddFlash.message || '',
      timer: 2200,
      showConfirmButton: false,
    });
  }
});
