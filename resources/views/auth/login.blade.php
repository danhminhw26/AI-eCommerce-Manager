<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Đăng nhập – AI E-commerce Manager</title>
<link rel="stylesheet" href="{{ asset('assets/css/app.css') }}">
</head>
<body>
<div id="login">
  <form class="lbox" method="POST" action="{{ url('/login') }}">
    @csrf
    <h2>AI E-commerce Manager</h2>
    <p class="mut" style="margin:0 0 14px">Đăng nhập để xem bảng điều khiển.</p>
    <label>Email
      <input name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
    </label>
    <label>Mật khẩu
      <input name="password" type="password" autocomplete="current-password" required>
    </label>
    <label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="remember" value="1" style="width:auto;margin:0"> Ghi nhớ đăng nhập</label>
    @if (session('setup_done'))<div role="status" style="color:var(--g);margin-bottom:8px">Đã tạo tài khoản. Hãy đăng nhập.</div>@endif
    <div class="neg" role="alert" style="min-height:22px;margin-top:8px">{{ $errors->first() }}</div>
    <button class="pri" type="submit">Đăng nhập</button>
  </form>
</div>
</body>
</html>
