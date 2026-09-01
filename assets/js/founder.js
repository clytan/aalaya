/**
 * Founder profile behaviour — scroll reveals, name split, counters, timeline
 * draw, and marquee duplication.
 *
 * Works in two places:
 *   1. portfolio.php  — markup is in the document at load, so it self-runs.
 *   2. dashboard tab  — markup is injected later, so landing.js calls
 *                       window.initFounderProfile(container) after inserting it.
 *
 * Safe to call more than once: every step is guarded so a re-init cannot
 * double-split the name or duplicate the marquee.
 */
(function () {
  "use strict";

  var REDUCED = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  /* ---------- Name: split into per-character spans ---------------------- */

  function splitName(root) {
    var el = root.querySelector("[data-fdr-split]");
    if (!el || el.dataset.fdrSplitDone) return;
    el.dataset.fdrSplitDone = "1";

    var text = el.textContent.trim();
    el.textContent = "";
    // Keep the plain name available to screen readers as one string.
    el.setAttribute("aria-label", text);

    var i = 0;
    text.split("").forEach(function (ch) {
      if (ch === " ") {
        var sp = document.createElement("span");
        sp.className = "fdr-sp";
        sp.setAttribute("aria-hidden", "true");
        el.appendChild(sp);
        return;
      }
      var s = document.createElement("span");
      s.className = "fdr-ch";
      s.setAttribute("aria-hidden", "true");
      s.style.setProperty("--ci", i++);
      s.textContent = ch;
      el.appendChild(s);
    });
  }

  /* ---------- Reveal blocks on scroll ----------------------------------- */

  function revealOnScroll(root) {
    var items = [].slice.call(root.querySelectorAll(".fdr-rv"));
    if (!items.length) return;

    if (REDUCED || !("IntersectionObserver" in window)) {
      items.forEach(function (el) {
        el.classList.add("is-in");
      });
      return;
    }

    var io = new IntersectionObserver(
      function (entries) {
        entries.forEach(function (e) {
          if (!e.isIntersecting) return;
          e.target.classList.add("is-in");
          io.unobserve(e.target);
        });
      },
      { threshold: 0.12, rootMargin: "0px 0px -6% 0px" }
    );

    items.forEach(function (el) {
      // Anything already on screen reveals right away.
      var r = el.getBoundingClientRect();
      if (r.top < window.innerHeight * 0.92) {
        el.classList.add("is-in");
      } else {
        io.observe(el);
      }
    });
  }

  /* ---------- Count the stat figures up --------------------------------- */

  function countUp(el) {
    var target = parseInt(el.dataset.fdrCount, 10);
    var suffix = el.dataset.fdrSuffix || "";
    var truth = target + suffix;

    // rAF is throttled in hidden tabs; never strand the number at zero.
    if (REDUCED || document.hidden || isNaN(target)) {
      el.textContent = truth;
      return;
    }

    var duration = 1100;
    var start = performance.now();
    var done = false;

    function settle() {
      if (done) return;
      done = true;
      el.textContent = truth;
    }

    function tick(now) {
      if (done) return;
      var p = Math.min((now - start) / duration, 1);
      if (p >= 1) return settle();
      var eased = 1 - Math.pow(1 - p, 3); // easeOutCubic
      el.textContent = Math.round(target * eased) + suffix;
      requestAnimationFrame(tick);
    }

    setTimeout(settle, duration + 400); // safety net
    el.textContent = "0" + suffix;
    requestAnimationFrame(tick);
  }

  function initCounters(root) {
    var nums = [].slice.call(root.querySelectorAll("[data-fdr-count]"));
    if (!nums.length) return;

    if (!("IntersectionObserver" in window)) {
      nums.forEach(countUp);
      return;
    }

    var io = new IntersectionObserver(
      function (entries) {
        entries.forEach(function (e) {
          if (!e.isIntersecting) return;
          countUp(e.target);
          io.unobserve(e.target);
        });
      },
      { threshold: 0.5 }
    );

    nums.forEach(function (el) {
      io.observe(el);
    });
  }

  /* ---------- Timeline: draw the line as it scrolls past ---------------- */

  function initTimeline(root) {
    var tl = root.querySelector("[data-fdr-timeline]");
    if (!tl) return;

    var progress = tl.querySelector(".fdr-tl-progress");
    var items = [].slice.call(tl.querySelectorAll(".fdr-tl-item"));
    if (!progress) return;

    if (REDUCED) {
      progress.style.height = "100%";
      items.forEach(function (i) {
        i.classList.add("is-lit");
      });
      return;
    }

    var ticking = false;

    function draw() {
      ticking = false;
      var r = tl.getBoundingClientRect();
      var vh = window.innerHeight;

      // 0 when the track's top reaches 80% down the viewport,
      // 1 once its bottom has passed 55% up.
      var startAt = vh * 0.8;
      var endAt = vh * 0.25;
      var total = r.height + (startAt - endAt);
      var travelled = startAt - r.top;
      var pct = Math.max(0, Math.min(1, travelled / total));

      progress.style.height = pct * 100 + "%";

      // Light each node once the line has reached it.
      var filled = r.top + r.height * pct;
      items.forEach(function (item) {
        var ir = item.getBoundingClientRect();
        item.classList.toggle("is-lit", filled >= ir.top + 6);
      });
    }

    function onScroll() {
      // rAF never fires while the tab is hidden. Returning before the `ticking`
      // latch is set matters: otherwise it stays true forever and the timeline
      // stops updating permanently, even once the tab is visible again.
      if (document.hidden) return;
      if (ticking) return;
      ticking = true;
      requestAnimationFrame(draw);
    }

    function onVisible() {
      if (document.hidden) return;
      ticking = false; // clear any latch left by a dropped frame
      draw();
    }

    // The dashboard scrolls the window, so window events cover both surfaces.
    window.addEventListener("scroll", onScroll, { passive: true });
    window.addEventListener("resize", onScroll, { passive: true });
    document.addEventListener("visibilitychange", onVisible);
    tl._fdrCleanup = function () {
      window.removeEventListener("scroll", onScroll);
      window.removeEventListener("resize", onScroll);
      document.removeEventListener("visibilitychange", onVisible);
    };

    draw();
  }

  /* ---------- Marquee: duplicate the track for a seamless loop ---------- */

  function initMarquee(root) {
    var wrap = root.querySelector("[data-fdr-marquee]");
    if (!wrap) return;

    var track = wrap.querySelector(".fdr-marquee-track");
    if (!track || track.dataset.fdrCloned) return;
    track.dataset.fdrCloned = "1";

    if (REDUCED) {
      // No scroll — let the chips wrap onto lines instead.
      track.style.animation = "none";
      track.style.width = "auto";
      track.style.flexWrap = "wrap";
      return;
    }

    // The keyframe translates by -50%, so the content must be exactly doubled.
    var originals = [].slice.call(track.children);
    originals.forEach(function (node) {
      var c = node.cloneNode(true);
      c.setAttribute("aria-hidden", "true");
      track.appendChild(c);
    });
  }

  /* ---------- Entry point ------------------------------------------------ */

  function init(scope) {
    var root =
      (scope && scope.querySelector && scope.querySelector(".fdr")) ||
      (scope && scope.classList && scope.classList.contains("fdr") ? scope : null) ||
      document.querySelector(".fdr");

    if (!root || root.dataset.fdrReady === "1") return;
    root.dataset.fdrReady = "1";

    splitName(root);
    initMarquee(root);
    revealOnScroll(root);
    initCounters(root);
    initTimeline(root);
  }

  window.initFounderProfile = init;

  // Standalone page: run once the document is ready.
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", function () {
      init(document);
    });
  } else {
    init(document);
  }
})();
