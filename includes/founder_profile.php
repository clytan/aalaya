<?php
/**
 * Founder profile — shared markup partial.
 *
 * Rendered by both portfolio.php (standalone page) and user/partials/founder.php
 * (the "Founder" tab inside the logged-in dashboard), so the content only ever
 * lives in one place.
 *
 * Before including, set $founder_base to the relative path back to the project
 * root ('' from the root, '../' from /user). Styles: assets/css/founder.css.
 * Behaviour: assets/js/founder.js (scroll reveals, counters, timeline draw).
 * Everything is scoped under .fdr.
 */

$founder_base = $founder_base ?? '';

// Use the real photo once it is uploaded; fall back to the monogram.
$founder_photo_rel = 'uploads/portfolio/profile_photo.jpg';
$founder_has_photo = is_file(__DIR__ . '/../' . $founder_photo_rel);
?>
<div class="fdr" id="fdrRoot">

    <!-- ============================ HERO ============================ -->
    <header class="fdr-hero">
        <div class="fdr-aurora" aria-hidden="true">
            <span class="fdr-blob fdr-b1"></span>
            <span class="fdr-blob fdr-b2"></span>
            <span class="fdr-blob fdr-b3"></span>
        </div>
        <div class="fdr-grid-lines" aria-hidden="true"></div>

        <div class="fdr-hero-inner">
            <div class="fdr-avatar">
                <span class="fdr-ring fdr-ring-1" aria-hidden="true"></span>
                <span class="fdr-ring fdr-ring-2" aria-hidden="true"></span>
                <div class="fdr-avatar-core">
                    <?php if ($founder_has_photo): ?>
                        <img src="<?php echo htmlspecialchars($founder_base . $founder_photo_rel); ?>" alt="Punith Kumar">
                    <?php else: ?>
                        <span class="fdr-monogram">PK</span>
                    <?php endif; ?>
                </div>
            </div>

            <p class="fdr-eyebrow">
                <span class="fdr-dot" aria-hidden="true"></span> Founder &amp; Managing Director
            </p>

            <h1 class="fdr-name" data-fdr-split>Punith Kumar</h1>

            <p class="fdr-sub">S/O Krishna Bhandary</p>

            <div class="fdr-meta">
                <span class="fdr-pill"><i class="bi bi-geo-alt-fill"></i> Mangalore, Karnataka</span>
                <span class="fdr-pill fdr-pill-ok"><i class="bi bi-patch-check-fill"></i> Aalaya Founder</span>
            </div>
        </div>
    </header>

    <!-- =========================== STATS ============================ -->
    <section class="fdr-stats" aria-label="Career highlights">
        <div class="fdr-stat fdr-rv">
            <div class="fdr-stat-num" data-fdr-count="15" data-fdr-suffix="+">15+</div>
            <div class="fdr-stat-label">Years in<br>Construction</div>
        </div>
        <div class="fdr-stat fdr-rv">
            <div class="fdr-stat-num" data-fdr-count="2" data-fdr-suffix="">2</div>
            <div class="fdr-stat-label">National<br>Banks</div>
        </div>
        <div class="fdr-stat fdr-rv">
            <div class="fdr-stat-num" data-fdr-count="2" data-fdr-suffix="">2</div>
            <div class="fdr-stat-label">Years in<br>Law Practice</div>
        </div>
        <div class="fdr-stat fdr-rv">
            <div class="fdr-stat-num" data-fdr-count="3" data-fdr-suffix="+">3+</div>
            <div class="fdr-stat-label">Professional<br>Domains</div>
        </div>
    </section>

    <!-- ======================== TWO COLUMNS ========================= -->
    <div class="fdr-cols">

        <!-- Profile -->
        <section class="fdr-card fdr-rv">
            <h2 class="fdr-h">
                <span class="fdr-h-icon"><i class="bi bi-person-vcard"></i></span>
                Profile
            </h2>

            <div class="fdr-row">
                <div class="fdr-row-icon"><i class="bi bi-house-door"></i></div>
                <div class="fdr-row-body">
                    <div class="fdr-row-label">Residence</div>
                    <div class="fdr-row-value">Shree Hari Krishna, Kudupu Village</div>
                    <div class="fdr-row-sub">Kelrai Road, Mangalore</div>
                </div>
            </div>

            <div class="fdr-row">
                <div class="fdr-row-icon"><i class="bi bi-mortarboard"></i></div>
                <div class="fdr-row-body">
                    <div class="fdr-row-label">Qualification</div>
                    <div class="fdr-row-value">Diploma in Civil Engineering</div>
                    <div class="fdr-row-sub">Vivekananda Polytechnic, Puttur</div>
                </div>
            </div>

            <div class="fdr-row">
                <div class="fdr-row-icon"><i class="bi bi-journal-text"></i></div>
                <div class="fdr-row-body">
                    <div class="fdr-row-label">Legal Education</div>
                    <div class="fdr-row-value">2 Years Law Practice</div>
                    <div class="fdr-row-sub">Vivekananda Law College</div>
                </div>
            </div>
        </section>

        <!-- Journey -->
        <section class="fdr-card fdr-rv">
            <h2 class="fdr-h">
                <span class="fdr-h-icon"><i class="bi bi-signpost-split"></i></span>
                The Journey
            </h2>

            <div class="fdr-timeline" data-fdr-timeline>
                <span class="fdr-tl-track" aria-hidden="true"></span>
                <span class="fdr-tl-progress" aria-hidden="true"></span>

                <article class="fdr-tl-item">
                    <div class="fdr-tl-when">15 Years</div>
                    <h3 class="fdr-tl-role">Contractor, Builder &amp; Developer</h3>
                    <p class="fdr-tl-org">Civil Construction</p>
                </article>

                <article class="fdr-tl-item">
                    <div class="fdr-tl-when">Banking</div>
                    <h3 class="fdr-tl-role">Team Leader — Personal Loans</h3>
                    <p class="fdr-tl-org">HDFC Bank</p>
                </article>

                <article class="fdr-tl-item">
                    <div class="fdr-tl-when">Since 2006</div>
                    <h3 class="fdr-tl-role">Relationship Officer — Accounts</h3>
                    <p class="fdr-tl-org">ICICI Bank</p>
                </article>

                <article class="fdr-tl-item">
                    <div class="fdr-tl-when">2 Years</div>
                    <h3 class="fdr-tl-role">Law Practitioner</h3>
                    <p class="fdr-tl-org">Vivekananda Law College</p>
                </article>
            </div>
        </section>

    </div>

    <!-- =========================== SKILLS =========================== -->
    <section class="fdr-card fdr-rv fdr-skills-card">
        <h2 class="fdr-h">
            <span class="fdr-h-icon"><i class="bi bi-stars"></i></span>
            Expertise
        </h2>

        <div class="fdr-marquee" data-fdr-marquee>
            <div class="fdr-marquee-track">
                <span class="fdr-skill"><i class="bi bi-bricks"></i> Civil Construction</span>
                <span class="fdr-skill"><i class="bi bi-buildings"></i> Property Development</span>
                <span class="fdr-skill"><i class="bi bi-hammer"></i> Building Contractor</span>
                <span class="fdr-skill"><i class="bi bi-bank"></i> Banking &amp; Finance</span>
                <span class="fdr-skill"><i class="bi bi-cash-coin"></i> Personal Loans</span>
                <span class="fdr-skill"><i class="bi bi-journal-check"></i> Legal Knowledge</span>
                <span class="fdr-skill"><i class="bi bi-people"></i> Team Leadership</span>
                <span class="fdr-skill"><i class="bi bi-handshake"></i> Relationship Management</span>
            </div>
        </div>
    </section>

    <!-- ============================ CTA ============================= -->
    <section class="fdr-quote fdr-rv">
        <i class="bi bi-quote fdr-quote-mark" aria-hidden="true"></i>
        <p class="fdr-quote-text">
            Three decades across construction, banking and law — brought together
            to build Aalaya on ground the investor can stand on.
        </p>
        <div class="fdr-quote-by">
            <span class="fdr-quote-line" aria-hidden="true"></span>
            Punith Kumar, Founder
        </div>
    </section>

</div>
