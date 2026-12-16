function bindAuth(formId, action) {
  const form = document.querySelector(`#${formId}`);
  if (!form) return;
  form.addEventListener('submit', async event => {
    event.preventDefault();
    const error = document.querySelector('#formError');
    error.textContent = '';
    try {
      const response = await fetch(`/api.php?action=${action}`, {
        method: 'POST',
        headers: {
          'Accept': 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
        },
        credentials: 'same-origin',
        body: JSON.stringify(Object.fromEntries(new FormData(form)))
      });
      const contentType = response.headers.get('content-type') || '';
      if (!contentType.includes('application/json')) {
        throw new Error('Server tidak mengembalikan respons yang valid. Silakan muat ulang halaman.');
      }
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || 'Terjadi kesalahan');
      location.href = '/';
    } catch (e) {
      error.textContent = e.message;
    }
  });
}

async function handleGoogleCredential(response) {
  const error = document.querySelector('#formError');
  if (error) error.textContent = '';
  try {
    const res = await fetch('/google-auth.php', {
      method: 'POST',
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
      },
      credentials: 'same-origin',
      body: JSON.stringify({ credential: response.credential })
    });
    const contentType = res.headers.get('content-type') || '';
    if (!contentType.includes('application/json')) {
      throw new Error('Server tidak mengembalikan respons yang valid. Silakan muat ulang halaman.');
    }
    const result = await res.json();
    if (!res.ok) throw new Error(result.error || 'Login dengan Google gagal.');
    location.href = '/';
  } catch (e) {
    if (error) error.textContent = e.message;
  }
}

function renderGoogleButton() {
  const mount = document.querySelector('#googleBtnMount');
  const fallbackBtn = document.querySelector('#googleFallbackBtn');
  if (!mount || !window.google?.accounts?.id || !window.GOOGLE_CLIENT_ID) return;

  const isDark = window.SonoraTheme?.getTheme() === 'dark';
  const width = Math.min(360, Math.max(240, Math.floor(mount.parentElement?.clientWidth || 360)));
  mount.innerHTML = '';
  window.google.accounts.id.renderButton(mount, {
    type: 'standard',
    theme: isDark ? 'filled_black' : 'outline',
    size: 'large',
    text: 'continue_with',
    shape: 'pill',
    width,
    locale: 'id'
  });
  if (fallbackBtn) fallbackBtn.style.display = 'none';
}

function initGoogleAuth() {
  const fallbackBtn = document.querySelector('#googleFallbackBtn');
  const error = document.querySelector('#formError');

  if (!window.GOOGLE_CLIENT_ID) {
    fallbackBtn?.addEventListener('click', () => {
      if (error) {
        error.textContent = 'Google Login siap digunakan — isi GOOGLE_CLIENT_ID di file .env terlebih dahulu (lihat README.md).';
      }
    });
    return;
  }

  let attempts = 0;
  const timer = setInterval(() => {
    attempts++;
    if (window.google?.accounts?.id) {
      clearInterval(timer);
      window.google.accounts.id.initialize({
        client_id: window.GOOGLE_CLIENT_ID,
        callback: handleGoogleCredential
      });
      renderGoogleButton();
    } else if (attempts > 40) {
      clearInterval(timer);
    }
  }, 150);

  fallbackBtn?.addEventListener('click', () => {
    if (window.google?.accounts?.id) {
      window.google.accounts.id.prompt();
    } else if (error) {
      error.textContent = 'Skrip Google Sign-In sedang dimuat atau koneksi terhambat. Silakan coba sesaat lagi.';
    }
  });

  window.addEventListener('sonora:themechange', renderGoogleButton);
}

bindAuth('loginForm', 'login');
bindAuth('registerForm', 'register');
initGoogleAuth();
