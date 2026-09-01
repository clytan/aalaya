document.addEventListener("DOMContentLoaded", function () {
  const tabs = document.querySelectorAll(".category-tab");
  const profileToggle = document.getElementById("profileToggle");
  const profileMenu = document.getElementById("profileMenu");

  // Initial Load
  fetchContent("home");

  // ... (rest of the setup logic stays same)
  // Profile Dropdown Toggle
  if (profileToggle) {
    profileToggle.addEventListener("click", (e) => {
      e.stopPropagation();
      profileMenu.classList.toggle("show");
    });
  }

  // Close menu when clicking outside
  document.addEventListener("click", () => {
    if (profileMenu) profileMenu.classList.remove("show");
  });

  // Tab Switching Logic
  tabs.forEach((tab) => {
    tab.addEventListener("click", () => {
      tabs.forEach((t) => t.classList.remove("active"));
      tab.classList.add("active");
      tab.scrollIntoView({
        behavior: "smooth",
        inline: "center",
        block: "nearest",
      });
      fetchContent(tab.dataset.target);
    });
  });

  // --- SWIPE NAVIGATION ---
  let touchstartX = 0;
  let touchstartY = 0;
  let touchendX = 0;
  let touchendY = 0;
  const swipeThreshold = 80;

  const handleSwipe = () => {
    const diffX = touchstartX - touchendX;
    const diffY = touchstartY - touchendY;

    // If vertical scroll is significant, ignore horizontal swipe
    if (Math.abs(diffY) > Math.abs(diffX) || Math.abs(diffY) > 50) {
      return;
    }

    const currentActive = document.querySelector(".category-tab.active");
    if (!currentActive) return;

    const allTabs = Array.from(tabs);
    const currentIndex = allTabs.indexOf(currentActive);

    if (Math.abs(diffX) > swipeThreshold) {
      if (diffX > 0 && currentIndex < allTabs.length - 1) {
        // Swipe Left -> Next Tab
        allTabs[currentIndex + 1].click();
      } else if (diffX < 0 && currentIndex > 0) {
        // Swipe Right -> Previous Tab
        allTabs[currentIndex - 1].click();
      }
    }
  };

  const contentArea = document.getElementById("landingContent");
  contentArea.addEventListener(
    "touchstart",
    (e) => {
      // Prevent tab swipe if user is interacting with a carousel
      if (e.target.closest(".media-carousel")) return;

      touchstartX = e.changedTouches[0].clientX;
      touchstartY = e.changedTouches[0].clientY;
    },
    { passive: true },
  );

  contentArea.addEventListener(
    "touchend",
    (e) => {
      if (e.target.closest(".media-carousel")) return;

      touchendX = e.changedTouches[0].clientX;
      touchendY = e.changedTouches[0].clientY;
      handleSwipe();
    },
    { passive: true },
  );
});

let currentGalleryItems = [];

/** Content-shaped placeholders, so loading reads as the layout filling in. */
function skeletonFor(category) {
  if (category === "home") {
    const tile =
      '<div class="gl-skeleton" style="border-radius:18px"><div class="gl-sk-body"><div class="gl-sk-line w-45"></div><div class="gl-sk-line tall w-70"></div></div></div>';
    return `<div class="col-12">
        <div class="gl-skeleton" style="border-radius:22px"><div class="gl-sk-media" style="aspect-ratio:16/10"></div></div>
        <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:10px;margin-top:14px">
          ${tile}${tile}${tile}${tile}
        </div>
      </div>`;
  }

  if (category === "properties" || category === "advertisements") {
    const wide = category === "advertisements";
    const col = wide ? "col-12 mb-4" : "col-md-6 col-lg-4 mb-4";
    const count = wide ? 2 : 3;
    return Array.from(
      { length: count },
      () => `<div class="${col}">
          <div class="gl-skeleton">
            <div class="gl-sk-media"></div>
            <div class="gl-sk-body">
              <div class="gl-sk-line w-70"></div>
              <div class="gl-sk-line w-45"></div>
              <div class="gl-sk-line tall w-90"></div>
            </div>
          </div>
        </div>`,
    ).join("");
  }
  return '<div class="col-12 text-center py-5"><div class="spinner-border text-primary pulse"></div></div>';
}

/** Fetches one endpoint and returns its `data`, or null on any failure. */
async function fetchJson(url) {
  try {
    const r = await fetch(url);
    const j = await r.json();
    return j && j.success ? j.data : null;
  } catch (e) {
    return null;
  }
}

async function fetchContent(category) {
  const content = document.getElementById("landingContent");
  content.classList.remove("fade-in");
  content.innerHTML = skeletonFor(category);

  try {
    if (category === "founder") {
      // Static profile fragment — shared with the standalone portfolio.php page.
      const response = await fetch("partials/founder.php");
      content.innerHTML = await response.text();
      // Defined in assets/js/founder.js; shared with the standalone page.
      if (window.initFounderProfile) window.initFounderProfile(content);
    } else if (category === "home") {
      // Advertisements supply the hero banner media.
      const ads = await fetchJson("../api/admin/advertisements.php");
      renderHome(ads || []);
    } else if (category === "my-network") {
      const response = await fetch("../api/user/network.php");
      const result = await response.json();
      if (result.success) {
        renderNetwork(result.data);
      } else {
        content.innerHTML = `<div class="col-12 text-center py-5">
                    <p class="text-muted mb-3">${result.message}</p>
                    <a href="index.php" class="btn-primary" style="padding: 8px 16px; border-radius: 12px; font-size: 0.9rem;">Sign In to View</a>
                </div>`;
      }
    } else {
      let endpoint =
        category === "properties"
          ? "../api/admin/properties.php"
          : "../api/admin/advertisements.php";
      const response = await fetch(endpoint);
      const result = await response.json();
      if (result.success) {
        currentGalleryItems = result.data;
        renderGallery(result.data, category);
      }
    }

    setTimeout(() => content.classList.add("fade-in"), 10);
  } catch (error) {
    content.innerHTML =
      '<div class="col-12 text-center py-5">Failed to load content. Please try again.</div>';
  }
}

// ====== HOME PAGE ======
function renderHome(ads) {
  const content = document.getElementById("landingContent");
  const userElement = document.querySelector(".dropdown-header strong");
  const userName = userElement ? userElement.innerText.trim() : "Member";

  // --- Hero media: first video, else first image, else branded gradient ---
  let heroVideo = null;
  let heroImage = null;
  for (const ad of ads) {
    if (ad.media && ad.media.length) {
      for (const m of ad.media) {
        if (m.file_type === "video" && !heroVideo) heroVideo = "../" + m.file_path;
        if (m.file_type === "image" && !heroImage) heroImage = "../" + m.file_path;
      }
    }
    if (!heroImage && ad.image_path) heroImage = "../" + ad.image_path;
    if (heroVideo) break;
  }

  const heroMedia = heroVideo
    ? `<video src="${heroVideo}" autoplay muted loop playsinline preload="metadata" data-gl-video></video>`
    : heroImage
      ? `<img src="${heroImage}" alt="" loading="eager">`
      : "";

  const valueCard = (icon, title, text) => `
      <div class="hm-value hm-rv">
        <div class="hm-value-icon"><i class="bi ${icon}"></i></div>
        <h4>${title}</h4>
        <p>${text}</p>
      </div>`;

  const step = (n, title, text, glyph) => `
      <div class="hm-step hm-rv">
        <div class="hm-step-n">${n}</div>
        <h3>${title}</h3>
        <p>${text}</p>
        <i class="bi ${glyph} hm-step-glyph"></i>
      </div>`;

  content.innerHTML = `
    <div class="col-12">
      <div class="hm">

        <!-- ===================== HERO ===================== -->
        <header class="hm-hero">
          <div class="hm-hero-media">${heroMedia}</div>
          <div class="hm-aurora" aria-hidden="true">
            <span class="hm-blob hm-blob-1"></span>
            <span class="hm-blob hm-blob-2"></span>
          </div>

          <div class="hm-hero-body">
            <p class="hm-eyebrow"><span class="hm-dot" aria-hidden="true"></span> Welcome</p>
            <h1 class="hm-title" data-hm-split>${userName}</h1>
            <p class="hm-lede">Your gateway to premium property acquisitions</p>
            <div class="hm-actions">
              <button class="hm-btn hm-btn-primary" onclick="document.querySelector('[data-target=properties]').click()">
                <i class="bi bi-houses"></i> Browse Properties
              </button>
              <button class="hm-btn hm-btn-ghost" onclick="document.querySelector('[data-target=advertisements]').click()">
                <i class="bi bi-megaphone"></i> View Campaigns
              </button>
            </div>
          </div>
          <i class="bi bi-chevron-down hm-cue" aria-hidden="true"></i>
        </header>

        <!-- ==================== QUICK STATS ================= -->
        <section class="hm-values" aria-label="Why Aalaya">
          ${valueCard("bi-shield-check", "Verified", "All listings legally verified")}
          ${valueCard("bi-graph-up-arrow", "Growth", "High value assets")}
          ${valueCard("bi-lock-fill", "Secure", "Transparent transactions")}
          ${valueCard("bi-people-fill", "Network", "Exclusive member community")}
        </section>

        <!-- ====================== ABOUT ===================== -->
        <section class="hm-about hm-rv">
          <div class="hm-about-grid">
            <div>
              <span class="hm-sec-label">About Aalaya</span>
              <h2 class="hm-sec-title">Redefining Property Ownership</h2>
              <p class="hm-about-text">
                Aalaya is a next-generation property acquisition platform connecting
                verified buyers and sellers. We bring transparency, security, and
                premium opportunities to real estate ownership.
              </p>
              <ul class="hm-features">
                <li><i class="bi bi-check-circle-fill"></i> Legally verified property listings</li>
                <li><i class="bi bi-check-circle-fill"></i> Expert evaluation reports</li>
                <li><i class="bi bi-check-circle-fill"></i> Competitive bidding system</li>
                <li><i class="bi bi-check-circle-fill"></i> End-to-end transaction support</li>
              </ul>
            </div>
            <div class="hm-about-visual" aria-hidden="true">
              <span class="hm-ripple"></span>
              <span class="hm-ripple"></span>
              <span class="hm-ripple"></span>
              <i class="bi bi-buildings"></i>
            </div>
          </div>
        </section>

        <!-- ===================== STEPS ===================== -->
        <section class="hm-sec">
          <span class="hm-sec-label hm-rv">How It Works</span>
          <h2 class="hm-sec-title hm-rv">Own in 3 Simple Steps</h2>
          <div class="hm-steps">
            ${step("01", "Discover", "Browse verified premium properties and exclusive acquisition opportunities curated by our experts.", "bi-search")}
            ${step("02", "Evaluate", "Access legal opinions, evaluation reports, and complete documentation for informed decisions.", "bi-file-earmark-check")}
            ${step("03", "Acquire", "Place competitive bids and secure your asset with our transparent transaction system.", "bi-cash-stack")}
          </div>
        </section>

        <!-- ====================== CTA ====================== -->
        <section class="hm-cta hm-rv">
          <h2>Ready to Own?</h2>
          <p>Explore premium property listings and exclusive campaigns available now.</p>
          <div class="hm-actions">
            <button class="hm-btn hm-btn-primary" onclick="document.querySelector('[data-target=properties]').click()">
              <i class="bi bi-houses"></i> Browse Properties
            </button>
            <button class="hm-btn hm-btn-ghost" onclick="document.querySelector('[data-target=advertisements]').click()">
              <i class="bi bi-megaphone"></i> View Campaigns
            </button>
          </div>
        </section>

      </div>
    </div>`;

  initHome(content);
  autoplayVideosInView(content);
}

/** Splits the welcome name into characters and reveals blocks on scroll. */
function initHome(root) {
  const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  // --- Name split (each span carries its own gradient; see home.css) ---
  const title = root.querySelector("[data-hm-split]");
  if (title && !title.dataset.done) {
    title.dataset.done = "1";
    const text = title.textContent.trim();
    title.setAttribute("aria-label", text);
    title.textContent = "";
    let i = 0;
    for (const ch of text) {
      const s = document.createElement("span");
      s.setAttribute("aria-hidden", "true");
      if (ch === " ") {
        s.className = "hm-sp";
      } else {
        s.className = "hm-ch";
        s.style.setProperty("--ci", i++);
        s.textContent = ch;
      }
      title.appendChild(s);
    }
  }

  // --- Reveal blocks as they enter the viewport ---
  const reveals = [...root.querySelectorAll(".hm-rv")];
  if (!reveals.length) return;

  if (reduce || !("IntersectionObserver" in window)) {
    reveals.forEach((el) => el.classList.add("is-in"));
    return;
  }

  const io = new IntersectionObserver(
    (entries) => {
      entries.forEach((e) => {
        if (!e.isIntersecting) return;
        e.target.classList.add("is-in");
        io.unobserve(e.target);
      });
    },
    { threshold: 0.12, rootMargin: "0px 0px -6% 0px" },
  );

  reveals.forEach((el) => {
    // Anything already on screen reveals immediately.
    if (el.getBoundingClientRect().top < window.innerHeight * 0.92) {
      el.classList.add("is-in");
    } else {
      io.observe(el);
    }
  });
}

function showPropertyDetails(id) {
  const item = currentGalleryItems.find((p) => p.id == id);
  if (!item) return;

  const modal = document.getElementById("detailsModal");
  const modalBody = document.getElementById("modalDetailsContent");

  // Prepare Media Carousel for Modal
  let mediaItems = [];
  if (item.media && item.media.length > 0) {
    mediaItems = item.media;
  } else {
    mediaItems.push({
      file_path: item.image_path || "assets/images/logo-placeholder.png",
      file_type: "image",
    });
  }

  const modalCarouselHTML = `
        <div class="modal-media-wrapper mb-4">
            <div class="media-carousel" onscroll="updateIndicators(this)">
                ${mediaItems
                  .map(
                    (media, idx) => `
                    <div class="media-item" id="modal-media-${item.id}-${idx}">
                        <div class="expand-btn" onclick="openLightbox('../${media.file_path}', '${media.file_type}')">
                            <i class="bi bi-arrows-fullscreen"></i>
                        </div>
                        ${
                          media.file_type === "video"
                            ? `<video src="../${media.file_path}" muted loop playsinline onclick="this.paused ? this.play() : this.pause()"></video>
                               <div class="video-overlay" onclick="const v = this.previousElementSibling; v.paused ? v.play() : v.pause();">
                                   <i class="bi bi-play-fill text-white h1"></i>
                               </div>`
                            : `<img src="../${media.file_path}" alt="${item.title}">`
                        }
                    </div>
                `,
                  )
                  .join("")}
            </div>
            ${
              mediaItems.length > 1
                ? `
                <div class="carousel-indicators-custom">
                    ${mediaItems
                      .map(
                        (_, idx) => `
                        <div class="carousel-dot ${idx === 0 ? "active" : ""}"></div>
                    `,
                      )
                      .join("")}
                </div>
            `
                : ""
            }
        </div>
    `;

  const displayTitle = item.title || "Luxury Property";
  const statusBadge = `<span class="badge ${item.status === "sold" ? "bg-danger" : "bg-success"} mb-3">${(item.status || "AVAILABLE").toUpperCase()}</span>`;

  modalBody.innerHTML = `
        <div class="property-details-view">
            ${modalCarouselHTML}
            
            <div class="mb-4">
                ${statusBadge}
                <h2 class="fw-extrabold mb-1">${displayTitle}</h2>
                <p class="text-white-50"><i class="bi bi-geo-alt"></i> ${item.location || "Premium Location"}</p>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-6">
                    <div class="p-3 rounded-4 h-100" style="background: rgba(255, 255, 255, 0.05); border: 1px solid rgba(255, 255, 255, 0.1); overflow: hidden;">
                        <small class="text-white-50 d-block mb-1">Owner</small>
                        <span class="fw-bold text-white d-block text-truncate">${item.owner_name || "Verified Partner"}</span>
                    </div>
                </div>
                ${
                  item.price && parseFloat(item.price) > 0
                    ? `
                <div class="col-6">
                    <div class="p-3 rounded-4 h-100" style="background: rgba(255, 255, 255, 0.05); border: 1px solid rgba(255, 255, 255, 0.1); overflow: hidden;">
                        <small class="text-white-50 d-block mb-1">Price</small>
                        <span class="fw-bold lotus-gradient-text d-block text-truncate" style="font-size: 1rem;" title="₹${parseFloat(item.price).toLocaleString()}">₹${parseFloat(item.price).toLocaleString()}</span>
                    </div>
                </div>
                `
                    : ""
                }
            </div>

            <div class="mb-4">
                <h5 class="fw-bold mb-3">About this Property</h5>
                <p class="text-white-50" style="line-height: 1.6;">${item.description || "No description provided."}</p>
            </div>

            <div class="mb-4">
                <h5 class="fw-bold mb-3">Verified Documents</h5>
                <div class="d-grid gap-2">
                    ${
                      item.legal_opinion_path
                        ? `
                        <a href="../${item.legal_opinion_path}" target="_blank" class="btn btn-outline-light border-1 rounded-4 text-start p-3" style="background: rgba(255, 255, 255, 0.05); border: 1px solid rgba(255, 255, 255, 0.1);">
                            <i class="bi bi-file-earmark-check-fill me-2 text-primary"></i> Legal Opinion Report
                        </a>
                    `
                        : '<div class="text-white-50 small p-3 rounded-4" style="background: rgba(255, 255, 255, 0.05); border: 1px solid rgba(255, 255, 255, 0.1);"><i class="bi bi-info-circle me-2"></i> Legal document pending verification</div>'
                    }
                    
                    ${
                      item.evaluation_path
                        ? `
                        <a href="../${item.evaluation_path}" target="_blank" class="btn btn-outline-light border-1 rounded-4 text-start p-3" style="background: rgba(255, 255, 255, 0.05); border: 1px solid rgba(255, 255, 255, 0.1);">
                            <i class="bi bi-file-earmark-bar-graph-fill me-2 text-primary"></i> Evaluation Report
                        </a>
                    `
                        : '<div class="text-white-50 small p-3 rounded-4" style="background: rgba(255, 255, 255, 0.05); border: 1px solid rgba(255, 255, 255, 0.1);"><i class="bi bi-info-circle me-2"></i> Evaluation report pending</div>'
                    }
                </div>
            </div>
            
            /*
            ${
              item.status !== "sold"
                ? `
            <div class="mb-4">
                <h5 class="fw-bold mb-3">Place a Bid</h5>
                <div class="p-3 rounded-4" style="background: rgba(255, 255, 255, 0.05); border: 1px solid rgba(255, 255, 255, 0.1);">
                    ${item.highest_bid ? `<p class="mb-2 text-success"><i class="bi bi-hammer me-2"></i><strong>Current Highest Bid: ₹${parseFloat(item.highest_bid).toLocaleString()}</strong></p>` : ""}
                    <p class="small text-white-50 mb-3">Investors can bid for this property. Bids are reviewed by admin.</p>
                    <form id="biddingForm" class="d-flex gap-2">
                        <input type="number" name="bid_amount" class="form-control bg-dark border-secondary text-white rounded-3" placeholder="Enter bid amount" required min="1">
                        <button type="submit" class="btn btn-primary rounded-3 px-4">Bid</button>
                    </form>
                </div>
            </div>
            `
                : `
            <div class="mb-4 p-3 rounded-4 text-center" style="background: rgba(239, 68, 68, 0.1); border: 1px solid rgba(239, 68, 68, 0.2);">
                <i class="bi bi-lock-fill text-danger me-2"></i>
                <span class="text-danger fw-bold">This property has been sold. Bidding is closed.</span>
            </div>
            `
            }
            */

            <div class="mb-4 p-4 rounded-4 text-center" style="background: rgba(255, 255, 255, 0.03); border: 1px solid rgba(255, 255, 255, 0.05);">
                <p class="text-white-50 mb-0">For more details or to express interest, please contact:</p>
                <h2 class="lotus-gradient-text mt-2 mb-0">9902766999</h2>
            </div>

            <!-- <button class="btn-primary w-100 py-3 mt-2" onclick="handleEnquire(this, 'property', ${item.id}, '${displayTitle.replace(/'/g, "\\'")}')">
                Express Interest & Enquire
            </button> -->
        </div>
    `;

  const bsModal = new bootstrap.Modal(modal);
  bsModal.show();

  // Attach bidding form listener
  const bidForm = document.getElementById("biddingForm");
  if (bidForm) {
    bidForm.addEventListener("submit", async function (e) {
      e.preventDefault();
      const btn = this.querySelector("button");
      const originalHTML = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

      try {
        const formData = new FormData(this);
        formData.append("property_id", id);
        const response = await fetch("../api/user/place_bid.php", {
          method: "POST",
          body: formData,
        });
        const result = await response.json();
        if (result.success) {
          showToast.success(result.message);
          this.reset();
          bsModal.hide();
        } else {
          showToast.error(result.message);
        }
      } catch (err) {
        showToast.error("Failed to place bid.");
      } finally {
        btn.disabled = false;
        btn.innerHTML = originalHTML;
      }
    });
  }
}

async function handleEnquire(button, type, id, title) {
  const originalContent = button.innerHTML;
  button.disabled = true;
  button.innerHTML =
    '<span class="spinner-border spinner-border-sm"></span> Processing...';

  try {
    const formData = new FormData();
    formData.append("type", type);
    formData.append("reference_id", id);
    formData.append("subject", `Interest in: ${title}`);
    formData.append("message", `User expressed interest in "${title}".`);

    const response = await fetch("../api/user/enquiries.php", {
      method: "POST",
      body: formData,
    });
    const result = await response.json();

    if (result.success) {
      showToast.success(
        "Our team has received your interest and will contact you shortly!",
      );
      const modalEl = document.getElementById("detailsModal");
      const modalInstance = bootstrap.Modal.getInstance(modalEl);
      if (modalInstance) modalInstance.hide();
    } else {
      showToast.error(result.message || "Failed to register interest.");
    }
  } catch (e) {
    showToast.error("Network error. Please try again.");
  } finally {
    button.innerHTML = originalContent;
    button.disabled = false;
  }
}

function renderGallery(items, category) {
  const content = document.getElementById("landingContent");
  const userElement = document.querySelector(".dropdown-header strong");
  const userName = userElement ? userElement.innerText.trim() : "Member";

  let heroHTML = "";
  if (category === "properties") {
    heroHTML = `
        <div class="col-12" style="display: none;">
            <section class="hero-section">
                <h2>Welcome, ${userName}.</h2>
                <p>Discover hand-picked premium real estate opportunities verified by our legal and financial experts.</p>
            </section>
        </div>
        `;
  }

  if (!items || items.length === 0) {
    const isProp = category === "properties";
    content.innerHTML =
      heroHTML +
      `<div class="col-12"><div class="gl-empty">
          <div class="gl-empty-icon"><i class="bi ${isProp ? "bi-houses" : "bi-megaphone"}"></i></div>
          <h4>${isProp ? "No listings yet" : "No campaigns yet"}</h4>
          <p>${isProp ? "New properties are added regularly — check back soon." : "New campaigns are added regularly — check back soon."}</p>
       </div></div>`;
    return;
  }

  const headHTML = `
      <div class="col-12">
        <div class="gl-section-head">
          <h2>${category === "properties" ? "Featured Properties" : "Latest Campaigns"}</h2>
          <span class="gl-count">${items.length} ${items.length === 1 ? "listing" : "listings"}</span>
        </div>
      </div>`;

  const cardsHTML = items
    .map((item, cardIndex) => {
      const isProperty = item.property_type !== undefined;
      const displayTitle =
        item.title && item.title.length > 3
          ? item.title
          : isProperty
            ? "Luxury Property"
            : "Exclusive Campaign";
      const displayType = (
        item.property_type ||
        item.ad_type ||
        "Premium"
      ).toUpperCase();
      const location = item.location || "Premium Location";
      const isSold = item.status === "sold";

      // ... media carousel stays same ...
      let mediaItems = [];
      if (item.media && item.media.length > 0) {
        mediaItems = item.media;
      } else {
        mediaItems.push({
          file_path: item.image_path || "assets/images/logo-placeholder.png",
          file_type: "image",
        });
      }

      const carouselHTML = `
            <div class="media-carousel" onscroll="updateIndicators(this)">
                ${mediaItems
                  .map(
                    (media, idx) => `
                    <div class="media-item" id="media-${item.id}-${idx}">
                        <div class="expand-btn" onclick="event.stopPropagation(); openLightbox('../${media.file_path}', '${media.file_type}')">
                            <i class="bi bi-arrows-fullscreen"></i>
                        </div>
                        ${
                          media.file_type === "video"
                            ? `<video src="../${media.file_path}" style="object-fit: contain;" muted loop playsinline preload="metadata" data-gl-video onmouseover="this.play()" onmouseout="this.pause()" onclick="event.stopPropagation(); this.paused ? this.play() : this.pause();"></video>
                               <div class="video-overlay" onclick="event.stopPropagation(); const v = this.previousElementSibling; v.paused ? v.play() : v.pause();">
                                   <i class="bi bi-play-fill text-white h1"></i>
                               </div>`
                            : `<img src="../${media.file_path}" loading="lazy" alt="${displayTitle}">`
                        }
                    </div>
                `,
                  )
                  .join("")}
            </div>
            ${
              mediaItems.length > 1
                ? `
                <button class="carousel-nav prev" onclick="event.stopPropagation(); navigateCarousel(this, -1)"><i class="bi bi-chevron-left"></i></button>
                <button class="carousel-nav next" onclick="event.stopPropagation(); navigateCarousel(this, 1)"><i class="bi bi-chevron-right"></i></button>
                <div class="carousel-indicators-custom">
                    ${mediaItems
                      .map(
                        (_, idx) => `
                        <div class="carousel-dot ${idx === 0 ? "active" : ""}"></div>
                    `,
                      )
                      .join("")}
                </div>
            `
                : ""
            }
            <span class="badge-tag ${isSold ? "bg-danger" : ""}">${isSold ? "SOLD" : displayType}</span>
        `;

      if (isProperty) {
        return `
            <div class="col-md-6 col-lg-4 mb-4 gl-card-wrap" style="--i:${cardIndex}">
                <div class="property-card ${isSold ? "sold-out" : ""}">
                    <div class="card-img-wrapper" onclick="showPropertyDetails(${item.id})">
                        ${carouselHTML}
                    </div>
                    <div class="card-body">
                        <h3 class="card-title" onclick="showPropertyDetails(${item.id})" style="cursor:pointer">${displayTitle}</h3>
                        <div class="card-meta">
                            <span><i class="bi bi-geo-alt"></i> ${location}</span>
                            <span class="gl-chip gl-chip-verified"><i class="bi bi-patch-check-fill"></i> Verified</span>
                        </div>
                        <div class="gl-price-well mt-auto">
                            <div class="gl-price-label">${isSold ? "Sold for" : "Asking price"}</div>
                            <span class="card-price">₹${parseFloat(item.price || 0).toLocaleString()}</span>
                            ${item.highest_bid ? `<span class="gl-bid"><i class="bi bi-hammer"></i> Highest bid ₹${parseFloat(item.highest_bid).toLocaleString()}</span>` : ""}
                        </div>
                        <button class="btn-primary w-100" onclick="showPropertyDetails(${item.id})">
                            View Details <i class="bi bi-arrow-right-short"></i>
                        </button>
                    </div>
                </div>
            </div>
            `;
      }

      // Advertisement Card Template
      return `
            <div class="col-12 mb-5 gl-card-wrap" style="--i:${cardIndex}">
                <div class="campaign-card professional-ad">
                    <div class="campaign-img-wrapper">
                         ${carouselHTML}
                         
                         <!-- Always Visible Title (Bottom Left) -->
                         <div class="card-basic-info">
                            <h3 class="mb-0 text-white text-shadow">${displayTitle}</h3>
                            <small class="text-white-50">${item.company_name || "Aalaya Partner"}</small>
                         </div>

                         <button class="info-toggle-btn" onclick="toggleAdInfo(this)" title="View Details">
                            <i class="bi bi-info-circle-fill"></i> Info
                         </button>

                         <div class="campaign-overlay">
                            <button class="overlay-close-btn" onclick="toggleAdInfo(this)">
                                <i class="bi bi-x-lg"></i>
                            </button>
                            <span class="badge-tag mb-3 px-3 py-2" style="letter-spacing: 2px;">${displayType}</span>
                            <div class="overlay-content text-center">
                                <h2 class="display-5 fw-bold text-white mb-2">${displayTitle}</h2>
                                <p class="text-white-50 lead mb-3">${item.company_name || "Aalaya Partner"}</p>
                                <p class="text-white d-none d-md-block mx-auto mb-4" style="max-width: 600px; opacity: 0.9;">${item.description || ""}</p>
                                <!-- <button class="btn btn-primary btn-lg rounded-pill px-5 fw-bold" onclick="handleEnquire(this, 'advertisement', ${item.id}, '${displayTitle.replace(/'/g, "\\'")}')">
                                    Enquire Now
                                </button> -->
                                <p class="text-white mt-4">For more details contact: <strong>9902766999</strong></p>
                            </div>
                         </div>
                    </div>
                </div>
            </div>
            `;
    })
    .join("");

  content.innerHTML = heroHTML + headHTML + cardsHTML;
  observeCards(content);
  autoplayVideosInView(content);
}

/**
 * Ad videos ship without a poster frame, so a paused one renders as a black
 * rectangle. Play them (muted) while they are on screen and pause them when
 * they leave, which shows real footage and keeps offscreen videos off the CPU.
 */
function autoplayVideosInView(container) {
  const videos = [...container.querySelectorAll("video[data-gl-video]")];
  if (!videos.length) return;

  const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  // Nudge the first frame in so the card is never an empty black box.
  videos.forEach((v) => {
    v.addEventListener(
      "loadedmetadata",
      () => {
        if (v.paused && v.currentTime === 0) v.currentTime = 0.05;
      },
      { once: true },
    );
  });

  if (reduce || !("IntersectionObserver" in window)) return;

  const io = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => {
        const v = entry.target;
        if (entry.isIntersecting) {
          // A rejected play (autoplay policy) is fine — the frame still shows.
          const p = v.play();
          if (p && p.catch) p.catch(() => {});
        } else {
          v.pause();
        }
      });
    },
    { threshold: 0.4 },
  );

  videos.forEach((v) => io.observe(v));
}

/**
 * Cards past the first screenful start with their entrance animation paused and
 * play it as they scroll into view, so a long list animates progressively
 * instead of firing every card at once behind the fold.
 */
function observeCards(container) {
  const cards = [...container.querySelectorAll(".gl-card-wrap")];
  if (!cards.length) return;

  if (!("IntersectionObserver" in window)) return; // animation just runs as-is

  const io = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add("gl-visible");
          io.unobserve(entry.target);
        }
      });
    },
    { rootMargin: "0px 0px -8% 0px", threshold: 0.05 },
  );

  cards.forEach((card, i) => {
    // The first few are on screen already — let them animate immediately.
    if (i < 3) return;
    card.classList.add("gl-deferred");
    // Restart the delay from zero once it scrolls in.
    card.style.setProperty("--i", 0);
    io.observe(card);
  });
}

// Toggle Advertisement Info Overlay
window.toggleAdInfo = function (btn) {
  const wrapper = btn.closest(".campaign-img-wrapper");
  const overlay = wrapper.querySelector(".campaign-overlay");
  overlay.classList.toggle("show");
};

function renderNetwork(data) {
  const content = document.getElementById("landingContent");
  content.innerHTML = `
        <div class="col-12">

          <!-- Top stats row -->
          <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:12px; margin-bottom:16px;">
            <!-- Points -->
            <div style="background:#141417; border:1px solid rgba(255,255,255,0.06); border-radius:16px; padding:16px 18px;">
              <div style="font-size:0.68rem; text-transform:uppercase; letter-spacing:0.08em; color:rgba(255,255,255,0.35); font-weight:600; margin-bottom:4px;">Aalaya Points</div>
              <div class="lotus-gradient-text" style="font-size:1.5rem; font-weight:800; line-height:1;">${parseFloat(data.total_points || 0).toLocaleString()}</div>
            </div>
            <!-- Members -->
            <div style="background:#141417; border:1px solid rgba(255,255,255,0.06); border-radius:16px; padding:16px 18px;">
              <div style="font-size:0.68rem; text-transform:uppercase; letter-spacing:0.08em; color:rgba(255,255,255,0.35); font-weight:600; margin-bottom:4px;">Members</div>
              <div style="font-size:1.5rem; font-weight:800; color:#fff; line-height:1;">${data.referrals_count}</div>
            </div>
            <!-- Referral code -->
            <div style="background:#141417; border:1px solid rgba(255,255,255,0.06); border-radius:16px; padding:16px 18px;">
              <div style="font-size:0.68rem; text-transform:uppercase; letter-spacing:0.08em; color:rgba(255,255,255,0.35); font-weight:600; margin-bottom:4px;">Your Code</div>
              <div style="font-size:1rem; font-weight:700; color:#F969AA; letter-spacing:0.05em; line-height:1.2;">${data.referral_code}</div>
            </div>
          </div>

          <!-- Invite link button -->
          <button onclick="getInviteLink()" style="width:100%; background:linear-gradient(135deg,#F969AA,#BD2D6B); border:none; border-radius:14px; padding:14px; color:#fff; font-weight:700; font-size:0.9rem; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:8px; margin-bottom:20px; box-shadow:0 8px 24px rgba(217,69,137,0.3); letter-spacing:0.02em;">
            <i class="bi bi-link-45deg" style="font-size:1.1rem;"></i> Get Invite Link
          </button>

          <!-- Members section -->
          <div style="font-size:0.72rem; text-transform:uppercase; letter-spacing:0.1em; color:rgba(255,255,255,0.3); font-weight:600; margin-bottom:10px;">
            Referred Members
          </div>

          ${data.network && data.network.length > 0 ? data.network.map((m) => `
            <div style="background:#141417; border:1px solid rgba(255,255,255,0.05); border-radius:14px; padding:14px 16px; margin-bottom:8px; display:flex; align-items:center; gap:12px;">
              <!-- Avatar -->
              <div style="width:40px; height:40px; border-radius:50%; background:linear-gradient(135deg,#F969AA,#BD2D6B); display:flex; align-items:center; justify-content:center; font-weight:800; font-size:0.95rem; color:#fff; flex-shrink:0;">
                ${(m.full_name || '?').charAt(0).toUpperCase()}
              </div>
              <!-- Info -->
              <div style="flex:1; min-width:0;">
                <div style="color:#fff; font-weight:600; font-size:0.9rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${m.full_name || '—'}</div>
                <div style="color:rgba(255,255,255,0.35); font-size:0.75rem; margin-top:2px;">
                  <i class="bi bi-calendar3" style="margin-right:4px;"></i>${new Date(m.created_at).toLocaleDateString('en-IN', { day:'2-digit', month:'short', year:'numeric' })}
                </div>
              </div>
              <!-- Status -->
              <span style="display:inline-flex; align-items:center; gap:5px; padding:4px 12px; border-radius:20px; font-size:0.7rem; font-weight:700; text-transform:uppercase; letter-spacing:0.05em; flex-shrink:0;
                background:${m.status === 'active' ? 'rgba(34,197,94,0.12)' : 'rgba(234,179,8,0.1)'};
                color:${m.status === 'active' ? '#22c55e' : '#facc15'};
                border:1px solid ${m.status === 'active' ? 'rgba(34,197,94,0.25)' : 'rgba(234,179,8,0.2)'};">
                <span style="width:5px; height:5px; border-radius:50%; background:currentColor; display:inline-block;"></span>
                ${m.status === 'active' ? 'Active' : 'Pending'}
              </span>
            </div>
          `).join('') : `
            <div style="background:#141417; border:1px dashed rgba(255,255,255,0.07); border-radius:14px; padding:36px 20px; text-align:center;">
              <i class="bi bi-send" style="font-size:2rem; color:rgba(249,105,170,0.25); display:block; margin-bottom:10px;"></i>
              <p style="color:rgba(255,255,255,0.3); font-size:0.85rem; margin:0; line-height:1.5;">No members yet.<br>Share your invite link to get started.</p>
            </div>
          `}

        </div>
    `;
}

// Global function to update indicators on scroll
window.updateIndicators = function (carousel) {
  const card =
    carousel.closest(".card-img-wrapper") ||
    carousel.closest(".campaign-img-wrapper") ||
    carousel.closest(".modal-media-wrapper");
  if (!card) return;

  const indicators = card.querySelectorAll(".carousel-dot");
  if (indicators.length === 0) return;

  const scrollLeft = carousel.scrollLeft;
  const width = carousel.offsetWidth;
  const index = Math.round(scrollLeft / width);

  indicators.forEach((dot, idx) => {
    if (idx === index) dot.classList.add("active");
    else dot.classList.remove("active");
  });
};

// Full-screen Lightbox Logic
window.openLightbox = function (src, type) {
  const lightbox = document.getElementById("lightboxModal");
  const container = document.getElementById("lightboxMediaContainer");

  if (type === "video") {
    container.innerHTML = `<video src="${src}" controls autoplay loop class="w-100 h-auto" style="border-radius:12px;"></video>`;
  } else {
    container.innerHTML = `<img src="${src}" class="w-100 h-auto" style="border-radius:12px; object-fit: contain; max-height:85vh;">`;
  }

  lightbox.classList.add("show");
  document.body.style.overflow = "hidden";
};

window.closeLightbox = function () {
  const lightbox = document.getElementById("lightboxModal");
  const container = document.getElementById("lightboxMediaContainer");
  container.innerHTML = "";
  lightbox.classList.remove("show");
  document.body.style.overflow = "";
};

// Desktop Carousel Navigation
window.navigateCarousel = function (button, direction) {
  const wrapper =
    button.closest(".card-img-wrapper") ||
    button.closest(".campaign-img-wrapper") ||
    button.closest(".modal-media-wrapper");
  if (!wrapper) return;

  const carousel = wrapper.querySelector(".media-carousel");
  if (!carousel) return;

  const itemWidth = carousel.offsetWidth;
  const currentScroll = carousel.scrollLeft;
  const newScroll = currentScroll + direction * itemWidth;

  carousel.scrollTo({
    left: newScroll,
    behavior: "smooth",
  });
};

// --- ADMIN REGISTRATION LOGIC ---
window.showRegisterModal = function () {
  let modal = document.getElementById("registerMemberModal");
  if (!modal) {
    // Create Modal HTML if not exists
    const modalHTML = `
            <div class="modal fade" id="registerMemberModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content" style="border-radius: 24px; border: none; background: #141417; color: #f8fafc;">
                        <div class="modal-header border-0 p-4 pb-0">
                            <h5 class="modal-title fw-bold">Register New Member</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body p-4">
                            <form id="adminRegisterForm">
                                <div class="mb-3">
                                    <label class="form-label small text-white-50">Full Name</label>
                                    <input type="text" name="full_name" class="form-control bg-dark border-secondary text-white rounded-3" placeholder="Enter Full Name" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small text-white-50">Phone Number</label>
                                    <input type="tel" name="phone" class="form-control bg-dark border-secondary text-white rounded-3" placeholder="+91 0000000000" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small text-white-50">Aadhaar Number</label>
                                    <input type="text" name="aadhaar_number" class="form-control bg-dark border-secondary text-white rounded-3" placeholder="0000 0000 0000" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small text-white-50">PAN Number</label>
                                    <input type="text" name="pan_number" class="form-control bg-dark border-secondary text-white rounded-3" placeholder="ABCDE1234F" style="text-transform: uppercase;" required>
                                </div>
                                <button type="submit" class="btn-primary w-100 py-3 mt-3">Register Member</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        `;
    document.body.insertAdjacentHTML("beforeend", modalHTML);
    modal = document.getElementById("registerMemberModal");

    // Add listener for form
    document
      .getElementById("adminRegisterForm")
      .addEventListener("submit", async function (e) {
        e.preventDefault();
        const btn = this.querySelector('button[type="submit"]');
        const originalHTML = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML =
          '<span class="spinner-border spinner-border-sm"></span> Registering...';

        try {
          const formData = new FormData(this);
          const response = await fetch("../api/user/admin_register_user.php", {
            method: "POST",
            body: formData,
          });
          const result = await response.json();

          if (result.success) {
            showToast.success(result.message);
            bootstrap.Modal.getInstance(modal).hide();
            this.reset();
            // Refresh network list
            fetchContent("my-network");
          } else {
            showToast.error(result.message);
          }
        } catch (error) {
          showToast.error("Request failed. Please check connection.");
        } finally {
          btn.disabled = false;
          btn.innerHTML = originalHTML;
        }
      });
  }

  const bsModal = new bootstrap.Modal(modal);
  bsModal.show();
};

window.getInviteLink = async function () {
  try {
    const res  = await fetch('../api/user/generate_invite_link.php');
    const data = await res.json();
    if (!data.success) { alert('Could not generate invite link: ' + data.message); return; }

    const link = data.link;

    // Build a simple modal to show + copy the link
    let modal = document.getElementById('inviteLinkModal');
    if (!modal) {
      document.body.insertAdjacentHTML('beforeend', `
        <div class="modal fade" id="inviteLinkModal" tabindex="-1" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="background:#1a1a1f; border:1px solid rgba(255,255,255,0.08); border-radius:20px; color:#fff;">
              <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">
                  <i class="bi bi-link-45deg me-2" style="color:#F969AA;"></i>Your Invitation Link
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
              </div>
              <div class="modal-body pt-3">
                <p class="text-white-50 small mb-3">Share this link with the person you want to invite. When they register through this link, you will automatically be set as their referrer.</p>
                <div style="background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:12px; padding:12px 16px; word-break:break-all; font-size:0.82rem; color:#e0e0e0;" id="inviteLinkText"></div>
                <button id="copyInviteLinkBtn" class="btn btn-sm mt-3 rounded-pill fw-bold"
                  style="background:linear-gradient(135deg,#F969AA,#BD2D6B); color:#fff; border:none; padding:8px 22px;">
                  <i class="bi bi-clipboard me-1"></i> Copy Link
                </button>
              </div>
            </div>
          </div>
        </div>`);
      modal = document.getElementById('inviteLinkModal');

      modal.querySelector('#copyInviteLinkBtn').addEventListener('click', function () {
        const text = document.getElementById('inviteLinkText').textContent;
        navigator.clipboard.writeText(text).then(() => {
          this.innerHTML = '<i class="bi bi-clipboard-check me-1"></i> Copied!';
          setTimeout(() => { this.innerHTML = '<i class="bi bi-clipboard me-1"></i> Copy Link'; }, 2500);
        });
      });
    }

    document.getElementById('inviteLinkText').textContent = link;
    new bootstrap.Modal(modal).show();

  } catch (err) {
    alert('Error generating invite link. Please try again.');
  }
};

window.showUserRegisterModal = function (referralCode) {
  let modal = document.getElementById("userRegisterModal");
  if (!modal) {
    const modalHTML = `
            <div class="modal fade" id="userRegisterModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content" style="border-radius: 24px; border: none; background: #141417; color: #f8fafc;">
                        <div class="modal-header border-0 p-4 pb-0">
                            <h5 class="modal-title fw-bold">Register New Member</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body p-4">
                            <form id="userRegisterForm">
                                <input type="hidden" name="referrer_code" id="modal_referrer_code">
                                <div class="mb-3">
                                    <label class="form-label small text-white-50">Full Name</label>
                                    <input type="text" name="full_name" class="form-control bg-dark border-secondary text-white rounded-3" placeholder="Enter Full Name" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small text-white-50">Phone Number</label>
                                    <input type="tel" name="phone" class="form-control bg-dark border-secondary text-white rounded-3" placeholder="10-digit Phone Number" maxlength="10" required pattern="[0-9]{10}">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small text-white-50">Password</label>
                                  <div class="position-relative">
                                    <input type="password" name="password" id="reg_password" class="form-control bg-dark border-secondary text-white rounded-3 pe-5" placeholder="Create Password" required minlength="6">
                                    <button type="button" class="btn btn-sm position-absolute top-50 end-0 translate-middle-y text-white-50" data-toggle-password="reg_password" style="background:none; border:none;">
                                      <i class="bi bi-eye"></i>
                                    </button>
                                  </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small text-white-50">Confirm Password</label>
                                  <div class="position-relative">
                                    <input type="password" name="confirm_password" id="reg_confirm_password" class="form-control bg-dark border-secondary text-white rounded-3 pe-5" placeholder="Confirm Password" required>
                                    <button type="button" class="btn btn-sm position-absolute top-50 end-0 translate-middle-y text-white-50" data-toggle-password="reg_confirm_password" style="background:none; border:none;">
                                      <i class="bi bi-eye"></i>
                                    </button>
                                  </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small text-white-50">Aadhaar Number</label>
                                    <input type="text" name="aadhaar_number" class="form-control bg-dark border-secondary text-white rounded-3" placeholder="12-digit Aadhaar Number" maxlength="12" required pattern="[0-9]{12}">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small text-white-50">PAN Number</label>
                                    <input type="text" name="pan_number" class="form-control bg-dark border-secondary text-white rounded-3" placeholder="10-char PAN Number" maxlength="10" style="text-transform: uppercase;" required pattern="[A-Z]{5}[0-9]{4}[A-Z]{1}">
                                </div>
                                <button type="submit" class="btn-primary w-100 py-3 mt-3">Register Member</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        `;
    document.body.insertAdjacentHTML("beforeend", modalHTML);
    modal = document.getElementById("userRegisterModal");

    document
      .getElementById("userRegisterForm")
      .addEventListener("submit", async function (e) {
        e.preventDefault();
        const btn = this.querySelector('button[type="submit"]');
        const originalHTML = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML =
          '<span class="spinner-border spinner-border-sm"></span> Registering...';

        try {
          const formData = new FormData(this);
          const response = await fetch("../api/user/admin_register_user.php", {
            method: "POST",
            body: formData,
          });
          const result = await response.json();

          if (result.success) {
            showToast.success(result.message);
            bootstrap.Modal.getInstance(modal).hide();
            this.reset();
            fetchContent("my-network");
          } else {
            showToast.error(result.message);
          }
        } catch (error) {
          showToast.error("Request failed. Please check connection.");
        } finally {
          btn.disabled = false;
          btn.innerHTML = originalHTML;
        }
      });
  }

  document.getElementById("modal_referrer_code").value = referralCode;
  const bsModal = new bootstrap.Modal(modal);
  bsModal.show();

  modal.querySelectorAll('[data-toggle-password]').forEach(button => {
    button.onclick = function () {
      const input = document.getElementById(this.getAttribute('data-toggle-password'));
      if (!input) return;
      const icon = this.querySelector('i');
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      if (icon) icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
    };
  });
};
