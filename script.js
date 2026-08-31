if ('scrollRestoration' in history) {
  history.scrollRestoration = 'manual';
}

window.addEventListener('load', () => {
  if (window.location.hash) {
    history.replaceState(null, '', window.location.pathname + window.location.search);
  }
  window.scrollTo(0, 0);
});

const menuButton = document.querySelector('.menu-button');
const menu = document.querySelector('#main-menu');

menuButton?.addEventListener('click', () => {
  const isOpen = menuButton.getAttribute('aria-expanded') === 'true';
  menuButton.setAttribute('aria-expanded', String(!isOpen));
  menu?.classList.toggle('is-open', !isOpen);
});

menu?.querySelectorAll('a').forEach((link) => {
  link.addEventListener('click', () => {
    menuButton?.setAttribute('aria-expanded', 'false');
    menu.classList.remove('is-open');
  });
});

const header = document.querySelector('.header');
let previousScrollY = window.scrollY;
let headerTicking = false;

function updateHeader() {
  const currentScrollY = Math.max(window.scrollY, 0);
  const menuIsOpen = menuButton?.getAttribute('aria-expanded') === 'true';
  header?.classList.toggle('is-scrolled', currentScrollY > 8);

  if (currentScrollY < 24 || menuIsOpen) {
    header?.classList.remove('is-hidden');
  } else if (currentScrollY > previousScrollY + 4) {
    header?.classList.add('is-hidden');
  } else if (currentScrollY < previousScrollY - 4) {
    header?.classList.remove('is-hidden');
  }

  previousScrollY = currentScrollY;
  headerTicking = false;
}

window.addEventListener('scroll', () => {
  if (headerTicking) return;
  headerTicking = true;
  requestAnimationFrame(updateHeader);
}, { passive: true });

const year = document.querySelector('#year');
if (year) year.textContent = String(new Date().getFullYear());

const counters = document.querySelectorAll('.counter');
const numberFormatter = new Intl.NumberFormat('cs-CZ');
const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function setCounterValue(counter, value) {
  counter.textContent = numberFormatter.format(value);
}

function animateCounter(counter) {
  const target = Number(counter.dataset.target);
  if (!Number.isFinite(target) || counter.dataset.animated === 'true') return;

  counter.dataset.animated = 'true';
  if (reduceMotion) {
    setCounterValue(counter, target);
    return;
  }

  const duration = 1600;
  const startTime = performance.now();

  function updateCounter(currentTime) {
    const progress = Math.min((currentTime - startTime) / duration, 1);
    const easedProgress = 1 - Math.pow(1 - progress, 3);
    setCounterValue(counter, Math.round(target * easedProgress));
    if (progress < 1) requestAnimationFrame(updateCounter);
  }

  requestAnimationFrame(updateCounter);
}

if ('IntersectionObserver' in window) {
  const counterObserver = new IntersectionObserver((entries, observer) => {
    entries.forEach((entry) => {
      if (!entry.isIntersecting) return;
      animateCounter(entry.target);
      observer.unobserve(entry.target);
    });
  }, { threshold: 0.55 });

  counters.forEach((counter) => counterObserver.observe(counter));
} else {
  counters.forEach(animateCounter);
}

const contactForm = document.querySelector('.contact-form');
if (contactForm) {
  const fileInput = contactForm.querySelector('input[type="file"]');
  const fileStatus = contactForm.querySelector('.file-status');
  const feedback = contactForm.querySelector('.form-feedback');
  const submitButton = contactForm.querySelector('button[type="submit"]');
  const startedAt = contactForm.querySelector('[name="form_started_at"]');
  if (startedAt) startedAt.value = String(Date.now());

  fileInput?.addEventListener('change', () => {
    const count = fileInput.files?.length || 0;
    if (fileStatus) fileStatus.textContent = count ? `${count} ${count === 1 ? 'fotografie vybrána' : count < 5 ? 'fotografie vybrány' : 'fotografií vybráno'}` : 'Až 6 fotografií, každá nejvýše 5 MB';
  });

  contactForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    feedback?.classList.remove('is-visible', 'is-success', 'is-error');
    contactForm.querySelectorAll('[aria-invalid="true"]').forEach((field) => field.removeAttribute('aria-invalid'));

    if (!contactForm.checkValidity()) {
      contactForm.querySelectorAll(':invalid').forEach((field) => field.setAttribute('aria-invalid', 'true'));
      contactForm.reportValidity();
      return;
    }

    const files = Array.from(fileInput?.files || []);
    if (files.length > 6 || files.some((file) => file.size > 5 * 1024 * 1024)) {
      if (feedback) {
        feedback.textContent = files.length > 6 ? 'Vyberte nejvýše 6 fotografií.' : 'Každá fotografie může mít nejvýše 5 MB.';
        feedback.classList.add('is-visible', 'is-error');
      }
      return;
    }

    submitButton.disabled = true;
    const originalLabel = submitButton.textContent;
    submitButton.textContent = 'Odesílám…';
    try {
      const response = await fetch(contactForm.action, { method: 'POST', body: new FormData(contactForm), headers: { Accept: 'application/json' } });
      const result = await response.json().catch(() => ({}));
      if (!response.ok || !result.ok) throw new Error(result.message || 'Poptávku se nepodařilo odeslat. Zkuste to prosím znovu.');
      contactForm.reset();
      if (startedAt) startedAt.value = String(Date.now());
      if (fileStatus) fileStatus.textContent = 'Až 6 fotografií, každá nejvýše 5 MB';
      if (feedback) {
        feedback.textContent = result.message;
        feedback.classList.add('is-visible', 'is-success');
      }
    } catch (error) {
      if (feedback) {
        feedback.textContent = error.message;
        feedback.classList.add('is-visible', 'is-error');
      }
    } finally {
      submitButton.disabled = false;
      submitButton.textContent = originalLabel;
    }
  });
}
