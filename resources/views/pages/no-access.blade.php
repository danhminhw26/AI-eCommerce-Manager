<!DOCTYPE html>
<html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Không có quyền truy cập</title><link rel="stylesheet" href="{{ asset('assets/css/app.css') }}"></head>
<body><div id="login"><div class="lbox"><h2>Chưa được cấp quyền</h2>
<p class="mut">Tài khoản của bạn chưa có quyền xem trang nào. Hãy liên hệ chủ sở hữu để được cấp quyền.</p>
<form method="POST" action="{{ url('/logout') }}">@csrf<button class="pri" type="submit">Đăng xuất</button></form></div></div></body></html>
