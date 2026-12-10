<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Thiết lập lần đầu – AI E-commerce Manager</title>
<link rel="stylesheet" href="{{ asset('assets/css/app.css') }}">
</head>
<body>
<div id="login">
  <form class="lbox" method="POST" action="{{ url('/setup') }}">
    @csrf
    <h2>Thiết lập lần đầu</h2>
    <p class="mut" style="margin:0 0 14px">Tạo tài khoản chủ sở hữu để bắt đầu. Dữ liệu được lưu trên máy này.</p>
    <label>Tên của bạn<input name="name" value="{{ old('name') }}" required maxlength="150" autofocus></label>
    <label>Email đăng nhập<input name="email" type="email" value="{{ old('email') }}" required maxlength="190" autocomplete="username"></label>
    <label>Mật khẩu (tối thiểu 10 ký tự)<input name="password" type="password" required minlength="10" maxlength="100" autocomplete="new-password"></label>
    <label>Nhập lại mật khẩu<input name="password_confirmation" type="password" required minlength="10" maxlength="100" autocomplete="new-password"></label>
    <div class="neg" role="alert" style="min-height:22px;margin-top:8px">{{ $errors->first() }}</div>
    <button class="pri" type="submit">Tạo tài khoản</button>
  </form>
</div>
</body>
</html>
