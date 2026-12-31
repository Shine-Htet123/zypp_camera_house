document.addEventListener('DOMContentLoaded', () => {
  const filterToggle = document.getElementById('filterToggle');
  const filterDropdown = document.getElementById('filterDropdown');
  const filterForm = document.getElementById('filterForm');
  const filterClear = document.getElementById('filterClear');
  const deleteForm = document.getElementById('productDeleteForm');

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

  const showAlert = async (options = {}) => {
    const swal = await ensureSweetAlert();
    if (swal && typeof swal.fire === 'function') {
      return swal.fire(options);
    }

    const title = String(options?.title || '').trim();
    const text = String(options?.text || '').trim();
    const message = [title, text].filter(Boolean).join('\n\n');

    if (options?.showCancelButton) {
      const confirmed = window.confirm(message || 'Are you sure?');
      return {
        isConfirmed: confirmed,
        isDismissed: !confirmed,
        isDenied: false,
        value: confirmed,
      };
    }

    if (message) {
      window.alert(message);
    }

    return {
      isConfirmed: true,
      isDismissed: false,
      isDenied: false,
      value: true,
    };
  };

  const closeFilter = () => {
    filterDropdown?.classList.remove('open');
  };

  filterToggle?.addEventListener('click', (event) => {
    event.stopPropagation();
    filterDropdown?.classList.toggle('open');
  });

  filterForm?.addEventListener('submit', closeFilter);

  filterClear?.addEventListener('click', () => {
    const nextUrl = new URL(window.location.href);
    const query = nextUrl.searchParams.get('q') || '';
    nextUrl.search = '';
    if (query !== '') {
      nextUrl.searchParams.set('q', query);
    }
    window.location.href = nextUrl.toString();
  });

  document.addEventListener('click', (event) => {
    if (!filterDropdown || !filterToggle) return;
    if (!filterDropdown.contains(event.target) && !filterToggle.contains(event.target)) {
      closeFilter();
    }
  });

  document.querySelectorAll('.products-pagination a[aria-disabled="true"]').forEach((link) => {
    link.addEventListener('click', (event) => {
      event.preventDefault();
    });
  });

  document.querySelectorAll('.icon-btn.delete').forEach((button) => {
    button.addEventListener('click', () => {
      const productId = button.dataset.productId || '0';
      if (!deleteForm || !productId) return;

      showAlert({
        title: 'Delete this product?',
        text: 'This action cannot be undone.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Delete',
        cancelButtonText: 'Cancel',
      }).then(async (result) => {
        if (!result.isConfirmed) return;

        const formData = new FormData(deleteForm);
        formData.set('product_id', productId);

        window.AdminLoading?.show('Deleting product...');
        try {
          const response = await fetch(deleteForm.action || window.location.href, {
            method: 'POST',
            body: formData,
            headers: {
              'X-Requested-With': 'XMLHttpRequest',
              Accept: 'application/json',
            },
          });

          const payload = await response.json().catch(() => null);
          if (!response.ok || !payload?.success) {
            throw new Error(payload?.message || 'Delete failed.');
          }

          await showAlert({
            icon: 'success',
            text: payload.message || 'Product deleted successfully.',
            confirmButtonColor: '#3b2615',
          });
          window.location.reload();
        } catch (error) {
          await showAlert({
            icon: 'error',
            title: 'Delete failed',
            text: error.message || 'Delete failed.',
            confirmButtonColor: '#3b2615',
          });
        } finally {
          window.AdminLoading?.hide();
        }
      });
    });
  });

  if (window.adminProductsFlash && window.Swal) {
    Swal.fire({
      icon: window.adminProductsFlash.type === 'error' ? 'error' : 'success',
      text: window.adminProductsFlash.message || '',
      timer: 2200,
      showConfirmButton: false,
    });
  }
});
