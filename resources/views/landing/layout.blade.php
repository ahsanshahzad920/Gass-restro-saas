<!DOCTYPE html>
<html lang="en">
@php
    $lpApp = config('app.name', 'Dine In');
    $lpDesc = 'Your own ordering website, POS, kitchen display, QR table ordering and loyalty for independent restaurants. One flat monthly price, no commission.';
    $lpOg = \App\Support\Seo\OgImage::url($lpApp, __('Restaurant ordering, POS and websites'), '#161a33');
@endphp
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dine In — online ordering, POS and websites for restaurants</title>
<meta name="description" content="{{ $lpDesc }}">
<link rel="canonical" href="{{ url()->current() }}">
<meta property="og:type" content="website">
<meta property="og:title" content="Dine In — online ordering, POS and websites for restaurants">
<meta property="og:description" content="{{ $lpDesc }}">
<meta property="og:url" content="{{ url()->current() }}">
<meta property="og:image" content="{{ $lpOg }}">
<meta name="twitter:image" content="{{ $lpOg }}">
<meta name="twitter:card" content="summary_large_image">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<script>window.LANDING = @json($landing ?? []);</script>
@vite(['resources/css/dinein-landing.css', 'resources/js/dinein-landing.js'])
</head>
<body>

<!-- NAV -->
<nav>
  <div class="wrap">
    <a class="logo" href="#top"><i></i>Dine In</a>
    <ul><li><a href="#features">Features</a></li><li><a href="#templates">Templates</a></li><li><a href="#pricing">Pricing</a></li><li><a href="#faq">FAQ</a></li></ul>
    <div class="r"><a class="btn login" href="{{ route('login') }}">Log in</a><a class="btn pri" href="{{ route('signup') }}">Start free</a></div>
  </div>
</nav>

@yield('content')

<!-- FOOTER -->
<footer>
  <div class="wrap">
    <div class="fg">
      <div><a class="logo" href="#top" style="color:var(--ink)"><i></i>Dine In</a><p style="margin-top:14px;max-width:32ch">Online ordering, POS and websites for independent restaurants.</p></div>
      <div><h4>Product</h4><ul><li><a href="#features">Features</a></li><li><a href="#templates">Templates</a></li><li><a href="#pricing">Pricing</a></li><li><a href="{{ route('signup') }}">Start free trial</a></li></ul></div>
      <div><h4>Company</h4><ul><li><a href="{{ route('page', 'about') }}">About</a></li><li><a href="{{ route('page', 'contact') }}">Contact</a></li><li><a href="{{ route('blog') }}">Blog</a></li></ul></div>
      <div><h4>Legal</h4><ul><li><a href="{{ route('page', 'terms') }}">Terms of service</a></li><li><a href="{{ route('page', 'privacy') }}">Privacy policy</a></li><li><a href="{{ route('page', 'refunds') }}">Refund policy</a></li></ul></div>
      <div><h4>Contact</h4><ul><li><a href="{{ route('page', 'contact') }}">Contact us</a></li></ul></div>
    </div>
    <div class="fb"><span>© {{ date('Y') }} Dine In</span><span>Prices in USD and AUD</span></div>
  </div>
</footer>

</body>
</html>
