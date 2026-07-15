// HorizonStore — main.js (optimized)

// ── Mobile menu ──────────────────────────
function toggleMobileMenu() {
  document.getElementById("mobileMenu")?.classList.toggle("mob-open");
}

// ── Toast ─────────────────────────────────
function showToast(msg, type, dur) {
  type = type || "success";
  dur = dur || 3200;
  var el = document.createElement("div");
  var colors = {
    success: "rgba(76,175,125,.15)",
    error: "rgba(224,82,82,.15)",
    info: "rgba(201,168,76,.12)",
  };
  var icons = { success: "✓", error: "✗", info: "ℹ" };
  var borders = { success: "#4caf7d", error: "#e05252", info: "#c9a84c" };
  var bg = colors[type] || colors.info;
  var bdr = borders[type] || borders.info;
  var ico = icons[type] || icons.info;
  el.style.cssText =
    "position:fixed;bottom:24px;right:24px;z-index:999999;padding:12px 20px;border-radius:10px;font-size:.87rem;font-weight:500;max-width:340px;box-shadow:0 4px 24px rgba(0,0,0,.4);display:flex;align-items:center;gap:10px;animation:hsSlideIn .3s ease;background:" +
    bg +
    ";border:1px solid " +
    bdr +
    ";color:#f5f5f0";
  el.innerHTML =
    '<span style="color:' + bdr + ';font-weight:700">' + ico + "</span>" + msg;
  document.body.appendChild(el);
  setTimeout(function () {
    el.style.opacity = "0";
    el.style.transition = "opacity .3s";
    setTimeout(function () {
      el.remove();
    }, 300);
  }, dur);
}
var _sts = document.createElement("style");
_sts.textContent =
  "@keyframes hsSlideIn{from{transform:translateX(120%);opacity:0}to{transform:translateX(0);opacity:1}}";
document.head.appendChild(_sts);

// ── Add to cart AJAX (instant feedback) ─────────────────────
document.addEventListener("submit", async function (e) {
  var form = e.target.tagName === "FORM" ? e.target : e.target.closest("form");
  if (!form || !form.hasAttribute("data-cart")) return;
  e.preventDefault();

  var btn = form.querySelector("button[type=submit]");
  var origHTML = btn ? btn.innerHTML : "";

  // Feedback vizèl IMEDYATMAN — pa tann fetch la
  if (btn) {
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-check"></i>';
    btn.style.background = "#2d7a4e";
  }

  var url = form.getAttribute("action");

  try {
    var res = await fetch(url, { method: "POST", body: new FormData(form) });
    var text = await res.text();
    var clean = text.trim().replace(/^\uFEFF/, "");
    var data;
    try {
      data = JSON.parse(clean);
    } catch (pe) {
      showToast("Erè — eseye ankò", "error");
      return;
    }

    if (data.success) {
      showToast(data.message || "Ajoute nan panye! ✅", "success");
      document.querySelectorAll(".cart-count").forEach(function (el) {
        el.textContent = data.cart_count || "";
      });
      var badge = document.querySelector("#cartNavBtn .nav-badge");
      if (badge) badge.textContent = data.cart_count || "";
      else if (data.cart_count > 0) {
        var cb = document.getElementById("cartNavBtn");
        if (cb) {
          var b = document.createElement("span");
          b.className = "nav-badge";
          b.textContent = data.cart_count;
          cb.appendChild(b);
        }
      }
    } else {
      if (data.redirect) {
        window.location.href = data.redirect;
        return;
      }
      showToast(data.message || "Erè — eseye ankò", "error");
    }
  } catch (err) {
    showToast("Erè koneksyon", "error");
  } finally {
    if (btn) {
      btn.disabled = false;
      btn.innerHTML = origHTML;
      btn.style.background = "";
    }
  }
});

// ── Wishlist toggle AJAX ──────────────────
async function toggleWishlist(pid, btn) {
  // Feedback vizèl imedyatman
  btn.classList.toggle("active");
  try {
    var fd = new FormData();
    fd.append("product_id", pid);
    fd.append("_csrf", window._csrf || "");
    var res = await fetch(window._siteUrl + "/backend/api/wishlist.php", {
      method: "POST",
      body: fd,
    });
    var data = await res.json();
    if (data.success) {
      btn.classList.toggle("active", data.added);
      showToast(
        data.added ? "❤️ Ajoute nan wishlist" : "💔 Retire nan wishlist",
        "info",
      );
    } else {
      btn.classList.toggle("active"); // revert
    }
  } catch (e) {
    btn.classList.toggle("active"); // revert
    showToast("Erè", "error");
  }
}

// ── Flash sale timer ─────────────────────
function startTimer(endTs, hEl, mEl, sEl) {
  function tick() {
    var diff = Math.max(0, Math.floor((endTs - Date.now()) / 1000));
    if (hEl) hEl.textContent = String(Math.floor(diff / 3600)).padStart(2, "0");
    if (mEl)
      mEl.textContent = String(Math.floor((diff % 3600) / 60)).padStart(2, "0");
    if (sEl) sEl.textContent = String(diff % 60).padStart(2, "0");
    if (diff > 0) setTimeout(tick, 1000);
  }
  tick();
}

// ── Image preview before upload ──────────
function previewImages(input, gridId) {
  var grid = document.getElementById(gridId);
  if (!grid) return;
  Array.from(input.files).forEach(function (file) {
    var reader = new FileReader();
    reader.onload = function (e) {
      var div = document.createElement("div");
      div.className = "img-preview-item";
      div.innerHTML =
        '<img src="' +
        e.target.result +
        '"><div class="img-preview-del" onclick="this.parentElement.remove()">✕</div>';
      grid.appendChild(div);
    };
    reader.readAsDataURL(file);
  });
}

// ── Qty adjust — AJAX (pa rechaje paj) ───
function adjustQty(btn, delta) {
  var form = btn.closest("form");
  var input = form ? form.querySelector('input[name="qty"]') : null;
  if (!input) return;
  var v = parseInt(input.value) + delta;
  if (v < 1) v = 1;
  input.value = v;

  // Si se yon form ki gen data-cart, AJAX li — pa rechaje paj
  if (form && form.hasAttribute("data-cart")) {
    form.dispatchEvent(
      new Event("submit", { bubbles: true, cancelable: true }),
    );
  } else {
    form.submit();
  }
}

// ── Tabs ─────────────────────────────────
function showTab(id) {
  document.querySelectorAll(".tab-content").forEach(function (t) {
    t.classList.remove("active");
  });
  document.querySelectorAll(".tab-btn").forEach(function (b) {
    b.classList.remove("active");
  });
  var tc = document.getElementById("tab-" + id);
  if (tc) tc.classList.add("active");
  var tb = document.querySelector('[data-tab="' + id + '"]');
  if (tb) tb.classList.add("active");
}

// ── Coupon checkout ───────────────────────
function goToCheckoutWithCoupon() {
  var inp = document.getElementById("couponInput");
  var code = inp ? inp.value.trim().toUpperCase() : "";
  if (!code) {
    showToast("Antre yon kòd koupon", "error");
    return;
  }
  window.location.href =
    (window._siteUrl || "") +
    "/frontend/pages/checkout.php?coupon=" +
    encodeURIComponent(code);
}

// ── Confirm dialog ────────────────────────
function confirmAction(msg, form) {
  if (confirm(msg)) form.submit();
}

// ── Auto close flash ────────────────────
document.querySelectorAll(".flash-msg").forEach(function (el) {
  setTimeout(function () {
    el.style.opacity = "0";
    el.style.transition = "opacity .5s";
    setTimeout(function () {
      el.remove();
    }, 500);
  }, 5000);
});
