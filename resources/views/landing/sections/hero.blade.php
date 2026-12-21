<!-- HERO -->
<header class="hero" id="top">
  <div class="wrap">
    <div>
      <span class="pill"><b>New</b> Built for independent restaurants</span>
      <h1><span>Your own ordering website, POS and loyalty.</span> No commission.</h1>
      <p class="lead">Publish your menu on your own website, take pickup, delivery and table orders, run the kitchen screen and reward regulars — all for one flat monthly price.</p>
      <div class="cta"><a class="btn pri" href="{{ route('signup') }}">Start free trial →</a><a class="btn" href="#pricing">See pricing</a></div>
      <div class="ticks"><span>14-day free trial</span><span>No card needed</span><span>Cancel any time</span></div>
    </div>
    <div class="stage" id="stage">
      <div class="dash" aria-label="Animated restaurant admin dashboard with live orders">
        <div class="dbar"><i></i><i></i><i></i><span>admin.dinein.app/hub</span></div>
        <div class="dbody">
          <aside class="dside"><div class="lg">Dine In</div><span class="on">Hub</span><span>POS</span><span>Kitchen screen</span><span>Orders</span><span>Reservations</span><span>Menus</span><span>Products</span><span>Reports</span></aside>
          <div class="dmain">
            <div class="dtop"><div><strong>Hub</strong><small>Today · live</small></div><div class="dseg"><span class="on">Today</span><span>7d</span><span>30d</span></div></div>
            <div class="kpis">
              <div class="kpi" id="kp1"><small>Today's revenue</small><b id="kRev">$0</b><em>▲ vs yesterday</em></div>
              <div class="kpi" id="kp2"><small>Orders today</small><b id="kOrd">0</b><em>▲ vs yesterday</em></div>
              <div class="kpi" id="kp3"><small>Active orders</small><b id="kAct">0</b><em style="color:var(--mut)">in the kitchen</em></div>
            </div>
            <div class="dgrid">
              <div class="dcard"><div class="ch"><small>Revenue by hour</small><span class="live">Live</span></div><div class="bars" id="bars"></div></div>
              <div class="dcard"><small>Daily goal</small><div class="dnut" id="dnut"><div><b id="kGoal">0</b>of 40 orders</div></div></div>
            </div>
            <div class="dcard orders"><div class="ch" style="margin-bottom:4px"><small>Recent orders</small><small>Daily</small></div><div id="ordList"></div></div>
          </div>
        </div>
      </div>
      <canvas id="scene" aria-label="3D bowl of jollof rice with floating ingredients"></canvas>
      <div class="float f1" id="toast"><small><span class="dot"></span><span id="tT">New order · #1042</span></small><strong id="tB">2× Jollof rice · $31.00</strong></div>
      <div class="float f2"><small>This week</small><strong style="color:var(--em)">+128 orders · 0% commission</strong></div>
    </div>
  </div>
  <div class="scrollhint" aria-hidden="true"></div>
</header>
