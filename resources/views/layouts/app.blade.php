<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title') – AI E-commerce Manager</title>
<link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('assets/css/app.css') }}">
</head>
<body>
@php($menu = \App\Support\Menu::for(auth()->user()))
<div class="app">
  <nav id="nav">
    <h1>AI E-commerce Manager</h1>
    @foreach ($menu as $key => $item)
      <a href="{{ url($item['path']) }}" class="{{ $active === $key ? 'on' : '' }}">{{ $item['label'] }}</a>
    @endforeach
  </nav>
  <div class="wrap">
    <header>
      <button class="menu" id="menuBtn" aria-label="Mở menu">☰</button>
      <h2>@yield('title')</h2>
      <div class="hd" id="rangeBox" @if(!$usesRange) hidden @endif>
        <select id="rng" aria-label="Khoảng thời gian">
          <option value="today">Hôm nay</option><option value="yesterday">Hôm qua</option>
          <option value="7d">7 ngày</option><option value="30d">30 ngày</option>
          <option value="month">Tháng này</option><option value="lastmonth">Tháng trước</option>
          <option value="custom">Tùy chỉnh</option>
        </select>
        <input type="date" id="rfrom" hidden aria-label="Từ ngày"><input type="date" id="rto" hidden aria-label="Đến ngày">
      </div>
      <div class="hd">
        <button id="themeBtn" type="button" aria-label="Đổi giao diện sáng/tối">◐</button>
        <form method="POST" action="{{ url('/logout') }}">@csrf<button type="submit">Đăng xuất</button></form>
      </div>
    </header>
    <main id="main">@yield('content')</main>
  </div>
</div>
<div id="toasts" aria-live="polite"></div>
@if (auth()->user()->hasPermission('reports.view'))
<div id="bot" data-avatar="{{ asset('assets/images/bot-avatar.jpg') }}"></div>
@endif
<script>
window.APP = @json(['user' => ['name' => auth()->user()->name], 'perms' => auth()->user()->permissionNames(), 'page' => $active], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
</script>
<script src="{{ asset('assets/js/core.js') }}"></script>
@stack('scripts')
@if (auth()->user()->hasPermission('reports.view'))
<script src="{{ asset('assets/js/bot.js') }}"></script>
@endif
</body>
</html>
