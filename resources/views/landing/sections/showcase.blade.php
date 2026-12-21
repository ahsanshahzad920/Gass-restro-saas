<!-- CONNECTED FLOW (JS fills the tabs, slides and lightbox: see resources/js/dinein-landing.js) -->
<section class="sec fw-sec" id="features" aria-labelledby="fw-title">
  <div class="wrap">
    <div class="fw-head rv">
      <div>
        <p class="fw-eyebrow">Your daily operations</p>
        <h2 id="fw-title">One flow.<br><span>Every shift.</span></h2>
      </div>
      <div class="fw-intro">
        <p class="fw-strong">Everything works together.</p>
        <p class="lead">From the first click on your website to the final report, every order moves through one connected system &mdash; no tablets, no commission.</p>
      </div>
    </div>

    <div class="fw-body rv">
      <div class="fw-steps" id="fw-steps" role="tablist" aria-orientation="vertical" aria-label="Connected workflow">
        <div class="fw-cust"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>Customer</div>
        <div class="fw-line" id="fw-line"><span id="fw-fill"></span></div>
      </div>

      <div class="fw-card" role="tabpanel" id="fw-panel" tabindex="0">
        <div class="fw-topbar">
          <div class="fw-topdots" aria-hidden="true"><i></i><i></i><i></i></div>
          <span class="fw-bartitle" id="fw-bartitle"></span>
          <div class="fw-barr">
            <span class="fw-count"><span id="fw-cur">01</span> / 07</span>
            <button class="fw-ib" id="fw-pause" type="button" aria-label="Pause autoplay"></button>
            <button class="fw-ib" id="fw-next" type="button" aria-label="Next step"><svg viewBox="0 0 24 24"><path d="M9 6l6 6-6 6"/></svg></button>
          </div>
        </div>
        <div class="fw-shot" id="fw-shot">
          <button class="fw-expand" id="fw-expand" type="button" aria-label="Expand image"><svg viewBox="0 0 24 24"><path d="M9 3H3v6M15 3h6v6M9 21H3v-6M15 21h6v-6"/></svg></button>
        </div>
        <div class="fw-info">
          <div class="fw-info-l">
            <div class="fw-swap" id="fw-swap">
              <h3 id="fw-h3"></h3>
              <p class="lead" id="fw-desc"></p>
            </div>
          </div>
          <div class="fw-rule" aria-hidden="true"></div>
          <div class="fw-checks" id="fw-checks"></div>
          <div class="fw-prog" aria-hidden="true"><span id="fw-progfill"></span></div>
        </div>
      </div>
    </div>

    <div class="fw-foot"><span>Explore the connected workflow</span><span>Select a step or let the flow play.</span></div>
  </div>
</section>
<div class="fw-lb" id="fw-lb" hidden>
  <button class="fw-lb-close" id="fw-lbclose" type="button" aria-label="Close">&times;</button>
  <div id="fw-lbbody"></div>
</div>
