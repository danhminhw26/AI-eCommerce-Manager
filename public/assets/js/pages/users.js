(function () {
  const { $, $$, esc, api, table, errorBox, skeleton, pager, onPager, modal, toast } = ECM;
  const view = $('#view'); let roles = []; let page = 1; const me = ECM.APP.user && ECM.APP.user.name;

  async function load() {
    skeleton(view);
    try {
      const [p, r] = await Promise.all([api('users', { query: { page } }), api('roles')]);
      roles = r;
      view.innerHTML = `<div class="card"><div class="bar"><button class="pri" id="add">+ Thêm người dùng</button></div>
        ${table(['Tên', 'Email', 'Vai trò', 'Trạng thái', 'Đăng nhập gần nhất', ''], p.data.map((u) => [esc(u.name), esc(u.email), esc((u.roles[0] && u.roles[0].label) || '–'),
          u.is_active ? '<span class="tag ok">Hoạt động</span>' : '<span class="tag bad">Đã khóa</span>', esc(u.last_login_at ? String(u.last_login_at).replace('T', ' ').slice(0, 16) : 'Chưa đăng nhập'), `<button data-e="${u.id}">Sửa</button>`]))}${pager(p)}
        <p class="note">Không xóa tài khoản: hãy khóa để giữ lịch sử. Khóa, đổi mật khẩu hoặc đổi vai trò sẽ đăng xuất người đó khỏi mọi thiết bị. Phải còn ít nhất một chủ sở hữu hoạt động.</p></div>`;
      $('#add').addEventListener('click', () => form(null));
      $$('[data-e]', view).forEach((b) => b.addEventListener('click', () => form(p.data.find((u) => u.id === +b.dataset.e))));
      onPager(view, (n) => { page = n; load(); });
    } catch (e) { errorBox(view, e, load); }
  }

  function form(u) {
    const roleOpts = roles.map((r) => `<option value="${r.id}" ${u && u.roles[0] && u.roles[0].id === r.id ? 'selected' : ''}>${esc(r.label)}</option>`).join('');
    modal({
      title: u ? 'Sửa người dùng' : 'Thêm người dùng', submit: 'Lưu',
      body: `<div class="f"><label>Tên<input id="n" value="${esc(u ? u.name : '')}" required maxlength="150"></label>
        <label>Email<input id="e" type="email" value="${esc(u ? u.email : '')}" required maxlength="190"></label>
        <label>${u ? 'Mật khẩu mới (để trống nếu không đổi)' : 'Mật khẩu (tối thiểu 10 ký tự)'}<input id="p" type="password" autocomplete="new-password" minlength="10" maxlength="100" ${u ? '' : 'required'}></label>
        <label>Vai trò<select id="r">${roleOpts}</select></label>
        <label style="display:flex;gap:8px;align-items:center"><input id="a" type="checkbox" style="width:auto;margin:0" ${!u || u.is_active ? 'checked' : ''}> Tài khoản hoạt động</label></div>`,
      onSubmit: async (root, close) => {
        const body = { name: $('#n', root).value.trim(), email: $('#e', root).value.trim(), role_id: Number($('#r', root).value), is_active: $('#a', root).checked };
        const pw = $('#p', root).value; if (pw) body.password = pw;
        await api(u ? 'users/' + u.id : 'users', { method: u ? 'PUT' : 'POST', body });
        toast('Đã lưu người dùng.'); close(); load();
      },
    });
  }
  load();
})();
