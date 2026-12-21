<!-- CALCULATOR -->
<section class="sec calc">
  <div class="wrap">
    <div class="rv"><h2>How much do delivery-app commissions cost you?</h2><p class="lead" style="margin-top:18px">Put in your own numbers to compare what you pay in commission each month with a flat plan.</p></div>
    <div class="cbox rv">
      <div class="inp">
        <label>Orders a month<input id="o" type="number" inputmode="numeric" value="600" min="0"></label>
        <label>Average order ($)<input id="a" type="number" inputmode="decimal" value="30" min="0"></label>
        <label>Commission (%)<input id="c" type="number" inputmode="decimal" value="30" min="0" max="100"></label>
      </div>
      <div class="out">
        <div class="lost"><span>Commission a month</span><b id="r1">$5,400</b></div>
        <div><span>Growth plan a month</span><b>$200</b></div>
        <div class="cbar"><i id="b1" style="background:#f08a5d"></i><i id="b2" style="background:var(--em)"></i></div>
        <div class="keep"><span>You keep</span><b id="r2">$5,200</b></div>
      </div>
      <p style="font-size:13px;color:var(--mut);margin-top:12px">Card or PayPal processing fees from your payment provider still apply.</p>
    </div>
  </div>
</section>
