(() => {
  "use strict";

  const header = document.querySelector(".site-header");
  const menuToggle = document.getElementById("menu-toggle");
  const nav = document.getElementById("site-nav");
  const navLinks = Array.from(document.querySelectorAll(".nav-link"));
  const yearEl = document.getElementById("year");
  const toastEl = document.getElementById("toast");

  if (yearEl) {
    yearEl.textContent = new Date().getFullYear();
  }

  // Toast helper
  let toastTimer;
  function showToast(message) {
    if (!toastEl) return;
    toastEl.textContent = message;
    toastEl.classList.add("show");
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
      toastEl.classList.remove("show");
    }, 2600);
  }

  // Sticky header shadow
  function handleScroll() {
    if (header) {
      header.classList.toggle("scrolled", window.scrollY > 12);
    }
  }
  window.addEventListener("scroll", handleScroll, { passive: true });
  handleScroll();

  // Mobile menu
  if (menuToggle && nav) {
    menuToggle.addEventListener("click", () => {
      const isOpen = nav.classList.toggle("open");
      menuToggle.setAttribute("aria-expanded", String(isOpen));
      menuToggle.setAttribute("aria-label", isOpen ? "Fechar menu" : "Abrir menu");
    });

    nav.querySelectorAll("a").forEach((link) => {
      link.addEventListener("click", () => {
        nav.classList.remove("open");
        menuToggle.setAttribute("aria-expanded", "false");
        menuToggle.setAttribute("aria-label", "Abrir menu");
      });
    });
  }

  // Scroll reveal
  const revealItems = document.querySelectorAll(".reveal");
  if ("IntersectionObserver" in window && revealItems.length) {
    const revealObserver = new IntersectionObserver(
      (entries, observer) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            entry.target.classList.add("is-visible");
            observer.unobserve(entry.target);
          }
        });
      },
      { threshold: 0.14, rootMargin: "0px 0px -40px 0px" }
    );
    revealItems.forEach((el) => revealObserver.observe(el));
  } else {
    revealItems.forEach((el) => el.classList.add("is-visible"));
  }

  // Active navigation link on scroll
  const sections = navLinks
    .map((link) => document.querySelector(link.getAttribute("href")))
    .filter(Boolean);

  if ("IntersectionObserver" in window && sections.length) {
    const sectionObserver = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (!entry.isIntersecting) return;
          const id = `#${entry.target.id}`;
          navLinks.forEach((link) => {
            link.classList.toggle("active", link.getAttribute("href") === id);
          });
        });
      },
      { rootMargin: "-40% 0px -50% 0px" }
    );
    sections.forEach((sec) => sectionObserver.observe(sec));
  }

  // Fleet category filter
  const filterButtons = document.querySelectorAll(".filter-btn");
  const fleetCards = Array.from(document.querySelectorAll(".fleet-card"));

  filterButtons.forEach((btn) => {
    btn.addEventListener("click", () => {
      const filter = btn.dataset.filter;
      filterButtons.forEach((b) => {
        const active = b === btn;
        b.classList.toggle("active", active);
        b.setAttribute("aria-selected", String(active));
      });

      fleetCards.forEach((card) => {
        const match = filter === "todos" || card.dataset.category === filter;
        card.classList.toggle("hidden", !match);
        if (match) {
          card.classList.add("is-visible");
        }
      });
    });
  });

  // Lightbox
  const lightbox = document.getElementById("lightbox");
  const lightboxImg = document.getElementById("lightbox-img");
  const lightboxCaption = document.getElementById("lightbox-caption");
  const lightboxClose = document.getElementById("lightbox-close");
  const lightboxPrev = document.getElementById("lightbox-prev");
  const lightboxNext = document.getElementById("lightbox-next");
  let currentIndex = 0;

  function visibleTriggers() {
    return fleetCards
      .filter((card) => !card.classList.contains("hidden"))
      .map((card) => card.querySelector(".fleet-trigger"))
      .filter(Boolean);
  }

  function openLightbox(index) {
    const triggers = visibleTriggers();
    if (!triggers.length || !lightbox) return;
    currentIndex = (index + triggers.length) % triggers.length;
    const trigger = triggers[currentIndex];
    lightboxImg.src = trigger.dataset.full;
    lightboxImg.alt = trigger.dataset.caption || "Foto do veículo";
    lightboxCaption.textContent = trigger.dataset.caption || "";
    lightbox.hidden = false;
    document.body.style.overflow = "hidden";
  }

  function closeLightbox() {
    if (!lightbox) return;
    lightbox.hidden = true;
    document.body.style.overflow = "";
    lightboxImg.src = "";
  }

  fleetCards.forEach((card) => {
    const trigger = card.querySelector(".fleet-trigger");
    if (!trigger) return;
    trigger.addEventListener("click", () => {
      const idx = visibleTriggers().indexOf(trigger);
      openLightbox(idx >= 0 ? idx : 0);
    });
  });

  lightboxClose?.addEventListener("click", closeLightbox);
  lightboxPrev?.addEventListener("click", () => openLightbox(currentIndex - 1));
  lightboxNext?.addEventListener("click", () => openLightbox(currentIndex + 1));

  lightbox?.addEventListener("click", (e) => {
    if (e.target === lightbox) closeLightbox();
  });

  document.addEventListener("keydown", (e) => {
    if (!lightbox || lightbox.hidden) return;
    if (e.key === "Escape") closeLightbox();
    if (e.key === "ArrowLeft") openLightbox(currentIndex - 1);
    if (e.key === "ArrowRight") openLightbox(currentIndex + 1);
  });

  // Copy buttons
  document.querySelectorAll(".copy-btn").forEach((btn) => {
    btn.addEventListener("click", async () => {
      const value = btn.dataset.copy;
      if (!value) return;
      try {
        await navigator.clipboard.writeText(value);
        showToast("Copiado para a área de transferência!");
      } catch {
        showToast("Selecione e copie manualmente.");
      }
    });
  });

  // =========================================================================
  // Configuração do envio de orçamentos (SMTP próprio na VPS — 100% em português)
  // =========================================================================
  const QUOTE_EMAIL = "expressocarvalhodf@gmail.com";
  const QUOTE_ENDPOINT = "/api/enviar-orcamento.php";
  const WHATSAPP_NUMBER = "5561981751125";
  const MIN_FILL_SECONDS = 3;
  const COOLDOWN_SECONDS = 60;
  const COOLDOWN_KEY = "ec_last_quote_sent";

  const form = document.getElementById("contact-form");
  const feedback = document.getElementById("form-feedback");
  const btnEmail = document.getElementById("btn-send-email");
  const btnEmailLabel = btnEmail?.querySelector(".btn-label");
  const btnWhatsapp = document.getElementById("btn-send-whatsapp");
  const captchaQuestionEl = document.getElementById("captcha-question");
  const captchaAnswerEl = document.getElementById("captcha-answer");
  const captchaRefreshBtn = document.getElementById("captcha-refresh");
  const formLoadedAt = Date.now();
  let expectedAnswer = 0;

  function generateCaptcha() {
    if (!captchaQuestionEl) return;
    const a = Math.floor(Math.random() * 8) + 2; // 2..9
    const b = Math.floor(Math.random() * 8) + 1; // 1..8
    expectedAnswer = a + b;
    captchaQuestionEl.textContent = `${a} + ${b}?`;
    if (captchaAnswerEl) captchaAnswerEl.value = "";
  }
  generateCaptcha();
  captchaRefreshBtn?.addEventListener("click", generateCaptcha);

  function setFeedback(message, type) {
    if (!feedback) return;
    feedback.textContent = message;
    feedback.className = `form-feedback ${type}`;
  }

  function validateForm() {
    if (!form) return null;

    // 1. Honeypot check (bots fill hidden field)
    const honey = form.querySelector("#website")?.value.trim();
    if (honey) {
      return { bot: true };
    }

    // 2. Minimum fill-time check
    const elapsedSeconds = (Date.now() - formLoadedAt) / 1000;
    if (elapsedSeconds < MIN_FILL_SECONDS) {
      setFeedback("Aguarde alguns segundos antes de enviar a solicitação.", "error");
      return null;
    }

    // 3. Rate-limit cooldown
    const lastSent = Number(sessionStorage.getItem(COOLDOWN_KEY) || 0);
    const remaining = Math.ceil(COOLDOWN_SECONDS - (Date.now() - lastSent) / 1000);
    if (lastSent && remaining > 0) {
      setFeedback(`Aguarde ${remaining}s antes de enviar outro orçamento.`, "error");
      return null;
    }

    const nome = form.nome.value.trim();
    const telefone = form.telefone.value.trim();
    const email = form.email.value.trim();
    const servico = form.servico.value;
    const mensagem = form.mensagem.value.trim();

    if (!nome || !telefone || !email || !mensagem) {
      setFeedback("Por favor, preencha os campos obrigatórios (*).", "error");
      return null;
    }

    const emailValid = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
    if (!emailValid) {
      setFeedback("Informe um endereço de e-mail válido.", "error");
      return null;
    }

    // 4. Math human verification
    const userAnswer = Number((captchaAnswerEl?.value || "").trim());
    if (!captchaAnswerEl?.value.trim() || userAnswer !== expectedAnswer) {
      setFeedback("Resposta da verificação de segurança incorreta. Tente novamente.", "error");
      generateCaptcha();
      captchaAnswerEl?.focus();
      return null;
    }

    return { bot: false, nome, telefone, email, servico, mensagem };
  }

  function markSent() {
    sessionStorage.setItem(COOLDOWN_KEY, String(Date.now()));
    generateCaptcha();
  }

  // Option 1: Send directly via VPS SMTP endpoint (100% Portuguese HTML email)
  form?.addEventListener("submit", async (e) => {
    e.preventDefault();
    const data = validateForm();
    if (!data) return;

    if (data.bot) {
      form.reset();
      generateCaptcha();
      return;
    }

    btnEmail.disabled = true;
    btnWhatsapp.disabled = true;
    if (btnEmailLabel) btnEmailLabel.textContent = "Enviando...";
    setFeedback("Enviando sua solicitação de orçamento...", "");

    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), 15000);

    try {
      const response = await fetch(QUOTE_ENDPOINT, {
        method: "POST",
        signal: controller.signal,
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
        },
        body: JSON.stringify({
          botcheck: "",
          nome: data.nome,
          telefone: data.telefone,
          email: data.email,
          servico: data.servico,
          mensagem: data.mensagem,
        }),
      });
      clearTimeout(timeoutId);

      const result = await response.json().catch(() => ({}));
      if (response.ok && result.success) {
        markSent();
        form.reset();
        setFeedback(
          result.message || `Orçamento enviado com sucesso para ${QUOTE_EMAIL}! Entraremos em contato em breve.`,
          "success"
        );
        showToast("Orçamento enviado!");
      } else {
        throw new Error(result.message || "Falha no envio");
      }
    } catch (err) {
      clearTimeout(timeoutId);
      const isTimeout = err?.name === "AbortError";
      setFeedback(
        isTimeout
          ? "O servidor demorou para responder (tempo esgotado). Tente novamente ou use o botão do WhatsApp ao lado."
          : err?.message || "Não foi possível enviar o e-mail agora. Tente novamente ou envie pelo WhatsApp ao lado.",
        "error"
      );
      showToast(isTimeout ? "Tempo esgotado" : "Erro ao enviar e-mail");
    } finally {
      btnEmail.disabled = false;
      btnWhatsapp.disabled = false;
      if (btnEmailLabel) btnEmailLabel.textContent = "Enviar por e-mail";
    }
  });

  // Option 2: Send pre-filled quote via WhatsApp
  btnWhatsapp?.addEventListener("click", () => {
    const data = validateForm();
    if (!data) return;

    if (data.bot) {
      form.reset();
      generateCaptcha();
      return;
    }

    const text = encodeURIComponent(
      `Olá, Expresso Carvalho! Gostaria de solicitar um orçamento:\n\n` +
        `Nome: ${data.nome}\n` +
        `Telefone: ${data.telefone}\n` +
        `E-mail: ${data.email}\n` +
        `Serviço: ${data.servico}\n\n` +
        `Detalhes:\n${data.mensagem}`
    );

    markSent();
    window.open(`https://wa.me/${WHATSAPP_NUMBER}?text=${text}`, "_blank", "noopener,noreferrer");
    setFeedback("Abrimos o WhatsApp com os dados do orçamento preenchidos.", "success");
    showToast("Redirecionando para o WhatsApp!");
  });
})();
