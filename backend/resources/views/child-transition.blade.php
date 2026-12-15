<!doctype html>
<html lang="ar" dir="rtl">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>تأكيد بريد حساب تجويد</title>
<main>
    <h1>تأكيد البريد لتفعيل الحساب المستقل</h1>
    <form method="post" action="{{ $action }}">
        @csrf
        @if ($errors->any())
            <p role="alert">تحقّق من البريد وكلمة المرور وحاول مرة أخرى.</p>
        @endif
        <p><label>كلمة المرور <input name="password" type="password" minlength="8" autocomplete="new-password" required></label></p>
        <p><label>تأكيد كلمة المرور <input name="password_confirmation" type="password" minlength="8" autocomplete="new-password" required></label></p>
        <button type="submit">تأكيد البريد</button>
    </form>
</main>
</html>
