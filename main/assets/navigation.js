(function () {
  const header = document.querySelector('.topbar');
  const button = document.querySelector('.hamburger');
  const menu = document.querySelector('[data-nav-menu]');

  if (!header || !button || !menu) {
    return;
  }

  const desktopQuery = window.matchMedia('(min-width: 720px)');

  function setOpen(isOpen) {
    header.classList.toggle('nav-open', isOpen);
    button.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    button.setAttribute('aria-label', isOpen ? 'Close navigation' : 'Open navigation');
  }

  button.addEventListener('click', function () {
    setOpen(!header.classList.contains('nav-open'));
  });

  menu.addEventListener('click', function (event) {
    if (event.target.closest('a') && !desktopQuery.matches) {
      setOpen(false);
    }
  });

  document.addEventListener('click', function (event) {
    if (!desktopQuery.matches && header.classList.contains('nav-open') && !header.contains(event.target)) {
      setOpen(false);
    }
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      setOpen(false);
      button.focus();
    }
  });

  desktopQuery.addEventListener('change', function () {
    setOpen(false);
  });
}());

(function () {
  const openers = document.querySelectorAll('[data-modal-open]');
  const modals = document.querySelectorAll('[data-modal]');
  let activeModal = null;

  function openModal(id) {
    const modal = document.getElementById(id);
    if (!modal) {
      return;
    }
    activeModal = modal;
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('modal-lock');
    const firstInput = modal.querySelector('input, select, textarea, button');
    if (firstInput) {
      firstInput.focus();
    }
  }

  function closeModal() {
    if (!activeModal) {
      return;
    }
    activeModal.classList.remove('is-open');
    activeModal.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('modal-lock');
    activeModal = null;
  }

  openers.forEach(function (opener) {
    opener.addEventListener('click', function () {
      openModal(opener.getAttribute('data-modal-open'));
    });
  });

  modals.forEach(function (modal) {
    modal.addEventListener('click', function (event) {
      if (event.target === modal || event.target.closest('[data-modal-close]')) {
        closeModal();
      }
    });
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      closeModal();
    }
  });
}());
