<?php
/* Member area: sign up, log in, dashboard, create a site, settings. */
require __DIR__ . '/../app/bootstrap.php';

$a = $_GET['a'] ?? '';
$user = current_user();
if ($user && $user['role'] === 'admin' && $a !== 'logout') redirect('/admin/');
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && !csrf_ok()) { flash('Your session expired. Please try again.', 'err'); redirect('/account/' . ($a ? '?a=' . urlencode($a) : '')); }

/* ---------- Log out ---------- */
if ($a === 'logout') {
    if ($post) logout_user();
    redirect('/account/?a=login');
}

/* ---------- Sign up ---------- */
if ($a === 'signup') {
    if ($user) redirect('/account/');
    $err = ''; $name = ''; $email = '';
    if ($post) {
        $name = clean_text($_POST['name'] ?? '', 80);
        $email = strtolower(trim($_POST['email'] ?? ''));
        $pass = (string)($_POST['password'] ?? '');
        if (!empty($_POST['website'])) $err = 'Something went wrong. Please try again.'; // bot trap
        elseif (too_many('signup', 5, 3600)) $err = 'Too many sign-ups from this connection. Please try again later.';
        elseif ($name === '') $err = 'Please enter your name.';
        elseif (!valid_email($email)) $err = 'Please enter a valid email address.';
        elseif (strlen($pass) < 8) $err = 'Your password needs at least 8 characters.';
        elseif (q('SELECT 1 FROM users WHERE email = ?', [$email])->fetchColumn()) $err = 'An account with that email already exists. Try logging in.';
        else {
            note_attempt('signup');
            q('INSERT INTO users (email, name, pass, role, status, created_at) VALUES (?, ?, ?, ?, ?, ?)', [$email, $name, password_hash($pass, PASSWORD_DEFAULT), 'member', 'active', now()]);
            login_user(q('SELECT * FROM users WHERE email = ?', [$email])->fetch());
            flash('Welcome to Dropline, ' . $name . '! Let\'s build your free website.');
            redirect('/account/');
        }
    }
    page_head('Create your free website');
    echo '<section class="auth"><div class="auth-card"><h1>Create your free website</h1><p class="sub">Sign up in seconds. No credit card needed.</p>';
    if ($err) echo '<div class="flash err">' . h($err) . '</div>';
    echo '<form method="post" action="/account/?a=signup" class="form">' . csrf_field()
        . '<label>Your name<input name="name" required maxlength="80" autocomplete="name" value="' . h($name) . '"></label>'
        . '<label>Email<input type="email" name="email" required maxlength="190" autocomplete="email" value="' . h($email) . '"></label>'
        . '<label>Password <small>(at least 8 characters)</small><input type="password" name="password" required minlength="8" autocomplete="new-password"></label>'
        . '<label class="trap" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>'
        . '<button class="btn blue full" type="submit">Create my account</button></form>'
        . '<p class="alt-link">Already a member? <a href="/account/?a=login">Log in</a></p></div>'
        . '<aside class="auth-side"><h2>What you get, free</h2><ul class="ticks"><li>One website at dropline.us/s/yourname</li><li>Starter designs for business, portfolio or personal sites</li><li>Edit text, photos, colors and sections with a live preview</li><li>Looks great on phones, tablets and computers</li><li>Add your own domain any time from our store</li></ul></aside></section>';
    page_foot(); exit;
}

/* ---------- Forgot password: email a one-time reset link ---------- */
if ($a === 'forgot') {
    if ($user) redirect('/account/');
    $sent = false; $err = ''; $email = '';
    if ($post) {
        $email = strtolower(trim($_POST['email'] ?? ''));
        if (!valid_email($email)) $err = 'Please enter a valid email address.';
        elseif (too_many('forgot', 5, 3600)) $err = 'Too many requests from this connection. Please try again in an hour.';
        else {
            note_attempt('forgot');
            $row = q("SELECT * FROM users WHERE email = ? AND role = 'member' AND status = 'active'", [$email])->fetch();
            // At most 3 links per account per hour; the reply is the same either way, so the form never reveals who is a member.
            if ($row && (int)q('SELECT COUNT(*) FROM resets WHERE user_id = ? AND created_at > ?', [$row['id'], now() - 3600])->fetchColumn() < 3) {
                $link = SITE_URL . '/account/?a=reset&t=' . create_reset($row);
                $first = $row['name'] !== '' ? $row['name'] : 'there';
                send_mail($row['email'], 'Reset your Dropline password',
                    "Hi $first,\n\nSomeone (hopefully you) asked to reset the password for your Dropline website builder account.\n\n"
                    . "Choose a new password here:\n$link\n\n"
                    . "This link works once and expires in " . RESET_MINUTES . " minutes.\n\n"
                    . "If you didn't ask for this, you can ignore this email. Your password won't change.\n\n- The Dropline team\n" . SITE_URL . "\n");
            }
            $sent = true;
        }
    }
    page_head('Reset your password');
    echo '<section class="auth"><div class="auth-card"><h1>Reset your password</h1>';
    if ($sent) {
        echo '<div class="flash ok">If an account uses ' . h($email) . ', we\'ve sent it a link to choose a new password. It expires in ' . RESET_MINUTES . ' minutes.</div>'
            . '<p class="sub">Don\'t see it after a few minutes? Check your spam or junk folder, or <a href="/account/?a=forgot">try again</a>.</p>'
            . '<p class="alt-link"><a href="/account/?a=login">Back to log in</a></p></div></section>';
        page_foot(); exit;
    }
    echo '<p class="sub">Enter the email you signed up with and we\'ll send you a link to choose a new password.</p>';
    if ($err) echo '<div class="flash err">' . h($err) . '</div>';
    echo '<form method="post" action="/account/?a=forgot" class="form">' . csrf_field()
        . '<label>Email<input type="email" name="email" required maxlength="190" autocomplete="email" value="' . h($email) . '"></label>'
        . '<button class="btn blue full" type="submit">Email me a reset link</button></form>'
        . '<p class="alt-link"><a href="/account/?a=login">Back to log in</a></p></div></section>';
    page_foot(); exit;
}

/* ---------- Reset password from an emailed link ---------- */
if ($a === 'reset') {
    if ($user) redirect('/account/');
    $token = (string)($_GET['t'] ?? '');
    $reset = find_reset($token);
    if (!$reset) {
        page_head('Link expired');
        echo '<section class="auth"><div class="auth-card"><h1>This link has expired</h1><p class="sub">Reset links work once and expire after ' . RESET_MINUTES . ' minutes. You can ask for a new one.</p>'
            . '<a class="btn blue full" href="/account/?a=forgot">Send a new link</a><p class="alt-link"><a href="/account/?a=login">Back to log in</a></p></div></section>';
        page_foot(); exit;
    }
    $err = '';
    if ($post) {
        $p1 = (string)($_POST['new_password'] ?? ''); $p2 = (string)($_POST['confirm_password'] ?? '');
        if (strlen($p1) < 8) $err = 'Your password needs at least 8 characters.';
        elseif ($p1 !== $p2) $err = 'The two passwords don\'t match.';
        else {
            set_password($reset['user_id'], $p1);
            login_user(q('SELECT * FROM users WHERE id = ?', [$reset['user_id']])->fetch());
            flash('Your password was changed and you\'re logged in. Any other devices were signed out.');
            redirect('/account/');
        }
    }
    page_head('Choose a new password');
    echo '<section class="auth"><div class="auth-card"><h1>Choose a new password</h1><p class="sub">For ' . h($reset['email']) . '</p>';
    if ($err) echo '<div class="flash err">' . h($err) . '</div>';
    echo '<form method="post" action="/account/?a=reset&amp;t=' . h($token) . '" class="form">' . csrf_field()
        . '<input type="email" name="email" value="' . h($reset['email']) . '" autocomplete="username" hidden>'
        . '<label>New password <small>(at least 8 characters)</small><input type="password" name="new_password" required minlength="8" autocomplete="new-password"></label>'
        . '<label>Type it again<input type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></label>'
        . '<button class="btn blue full" type="submit">Save new password</button></form></div></section>';
    page_foot(); exit;
}

/* ---------- Log in ---------- */
if ($a === 'login' || !$user) {
    if ($user) redirect('/account/');
    $err = ''; $email = '';
    if ($post) {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $pass = (string)($_POST['password'] ?? '');
        if (too_many('login')) $err = 'Too many attempts. Please wait 15 minutes and try again.';
        else {
            $row = q("SELECT * FROM users WHERE email = ? AND role = 'member'", [$email])->fetch();
            if ($row && password_verify($pass, $row['pass'])) {
                if ($row['status'] !== 'active') $err = 'This account is suspended. Please contact support.';
                else {
                    if (password_needs_rehash($row['pass'], PASSWORD_DEFAULT)) q('UPDATE users SET pass = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $row['id']]);
                    login_user($row);
                    redirect('/account/');
                }
            } else { note_attempt('login'); $err = 'That email and password don\'t match.'; }
        }
    }
    page_head('Log in');
    echo '<section class="auth"><div class="auth-card"><h1>Member login</h1><p class="sub">Log in to edit and publish your website.</p>';
    if ($err) echo '<div class="flash err">' . h($err) . '</div>';
    echo '<form method="post" action="/account/?a=login" class="form">' . csrf_field()
        . '<label>Email<input type="email" name="email" required autocomplete="email" value="' . h($email) . '"></label>'
        . '<label>Password<input type="password" name="password" required autocomplete="current-password"></label>'
        . '<button class="btn blue full" type="submit">Log in</button></form>'
        . '<p class="alt-link">New here? <a href="/account/?a=signup">Create a free website</a></p>'
        . '<p class="alt-link small"><a href="/account/?a=forgot">Forgot your password?</a></p></div></section>';
    page_foot(); exit;
}

$user = require_member();
$site = user_site($user['id']);

/* ---------- Create a site ---------- */
if ($a === 'create' && $post) {
    $count = (int)q('SELECT COUNT(*) FROM sites WHERE user_id = ?', [$user['id']])->fetchColumn();
    if ($count >= MAX_SITES) { flash('Your free plan includes ' . MAX_SITES . ' website.', 'err'); redirect('/account/'); }
    $title = clean_text($_POST['title'] ?? '', 80) ?: 'My website';
    $kind = array_key_exists($_POST['starter'] ?? '', starter_templates()) ? $_POST['starter'] : 'business';
    $slug = strtolower(trim($_POST['slug'] ?? ''));
    if ($slug === '') $slug = suggest_slug($title);
    if ($p = slug_problem($slug)) { flash($p, 'err'); redirect('/account/'); }
    if (slug_taken($slug)) { flash('dropline.us/s/' . $slug . ' is already taken. Please pick another address.', 'err'); redirect('/account/'); }
    $data = normalize_site(starter_site($kind, $title));
    q('INSERT INTO sites (user_id, slug, title, draft, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)', [$user['id'], $slug, $data['title'], json_encode($data), 'draft', now(), now()]);
    $id = db()->lastInsertId();
    redirect('/account/builder.php?site=' . (int)$id);
}

/* ---------- Delete my site ---------- */
if ($a === 'delete-site' && $post && $site) {
    if (($_POST['confirm'] ?? '') !== $site['slug']) { flash('To delete, type your site address exactly.', 'err'); redirect('/account/?a=settings'); }
    q('DELETE FROM sites WHERE id = ? AND user_id = ?', [$site['id'], $user['id']]);
    flash('Your website was deleted. You can create a new one any time.');
    redirect('/account/');
}

/* ---------- Settings ---------- */
if ($a === 'settings') {
    if ($post && isset($_POST['name'])) {
        $name = clean_text($_POST['name'], 80);
        if ($name === '') flash('Please enter your name.', 'err');
        else { q('UPDATE users SET name = ? WHERE id = ?', [$name, $user['id']]); flash('Your name was updated.'); }
        redirect('/account/?a=settings');
    }
    if ($post && isset($_POST['new_password'])) {
        if (!password_verify((string)($_POST['current_password'] ?? ''), $user['pass'])) flash('Your current password is not correct.', 'err');
        elseif (strlen((string)$_POST['new_password']) < 8) flash('Your new password needs at least 8 characters.', 'err');
        else { set_password($user['id'], (string)$_POST['new_password'], true); flash('Your password was changed. Any other devices were signed out.'); }
        redirect('/account/?a=settings');
    }
    page_head('Settings', 'account', $user);
    echo '<h1>Settings</h1><div class="grid2">'
        . '<div class="panel"><h2>Your details</h2><form method="post" action="/account/?a=settings" class="form">' . csrf_field()
        . '<label>Name<input name="name" required maxlength="80" value="' . h($user['name']) . '"></label>'
        . '<label>Email<input value="' . h($user['email']) . '" disabled></label><button class="btn dark" type="submit">Save</button></form></div>'
        . '<div class="panel"><h2>Change password</h2><form method="post" action="/account/?a=settings" class="form">' . csrf_field()
        . '<label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label>'
        . '<label>New password <small>(at least 8 characters)</small><input type="password" name="new_password" required minlength="8" autocomplete="new-password"></label>'
        . '<button class="btn dark" type="submit">Change password</button></form></div></div>';
    if ($site) {
        echo '<div class="panel danger"><h2>Delete my website</h2><p>This permanently removes <b>dropline.us/s/' . h($site['slug']) . '</b> and its content. Uploaded photos may stay on the server.</p>'
            . '<form method="post" action="/account/?a=delete-site" class="form row">' . csrf_field()
            . '<label>Type <b>' . h($site['slug']) . '</b> to confirm<input name="confirm" required autocomplete="off"></label><button class="btn red" type="submit">Delete website</button></form></div>';
    }
    page_foot(); exit;
}

/* ---------- Dashboard ---------- */
page_head('My website', 'account', $user);
$first = h(explode(' ', $user['name'])[0] ?: 'there');
echo '<div class="hello"><h1>Hi ' . $first . '!</h1><p class="sub">Build, preview and publish your free website.</p></div>';
if (!$site) {
    echo '<div class="panel"><h2>Create your free website</h2><form method="post" action="/account/?a=create" class="form" id="createForm">' . csrf_field()
        . '<label>Website name<input name="title" id="cTitle" required maxlength="80" placeholder="e.g. Rivera Landscaping"></label>'
        . '<label>Web address<div class="addr"><span>dropline.us/s/</span><input name="slug" id="cSlug" maxlength="40" pattern="[a-z0-9-]{3,40}" placeholder="riveralandscaping"></div><small>Lowercase letters, numbers and hyphens. Leave blank and we\'ll make one from your name.</small></label>'
        . '<fieldset class="starters"><legend>Pick a starter design</legend>';
    $i = 0;
    foreach (starter_templates() as $k => $tpl) {
        echo '<label class="starter"><input type="radio" name="starter" value="' . h($k) . '"' . ($i++ === 0 ? ' checked' : '') . '><span class="st-art st-' . h($k) . '"></span><b>' . h($tpl['label']) . '</b><small>' . h($tpl['about']) . '</small></label>';
    }
    echo '</fieldset><button class="btn blue" type="submit">Create website and open the editor</button></form></div>';
} else {
    $live = $site['status'] === 'published';
    $url = site_url($site['slug']);
    echo '<div class="sitecard"><div class="sc-info"><span class="pill ' . ($live ? 'on' : 'off') . '">' . ($live ? 'Published' : 'Draft, not published yet') . '</span>'
        . '<h2>' . h($site['title']) . '</h2><p class="addr-line">dropline.us' . h($url) . '</p>'
        . '<p class="muted small">Last edited ' . h(date('M j, Y g:i A', (int)$site['updated_at'])) . ($site['published_at'] ? ' · Last published ' . h(date('M j, Y', (int)$site['published_at'])) : '') . '</p>'
        . '<div class="btnrow"><a class="btn blue" href="/account/builder.php?site=' . (int)$site['id'] . '">Edit website</a>'
        . '<a class="btn line" href="/account/preview.php?site=' . (int)$site['id'] . '" target="_blank" rel="noopener">Preview</a>'
        . ($live ? '<a class="btn line" href="' . h($url) . '" target="_blank" rel="noopener">View live site</a>' : '') . '</div></div>'
        . '<div class="sc-thumb"><iframe src="/account/preview.php?site=' . (int)$site['id'] . '" title="Preview of your website" loading="lazy" sandbox tabindex="-1"></iframe></div></div>';
    echo '<div class="grid3">'
        . '<div class="panel tip"><h3>Get your own domain</h3><p>Use a name like yourbusiness.com instead of a dropline.us address.</p><a class="btn dark" href="/#top">Search domains</a></div>'
        . '<div class="panel tip"><h3>Professional email</h3><p>Look professional with an address at your own domain.</p><a class="btn dark" href="/#shop">See email plans</a></div>'
        . '<div class="panel tip"><h3>Need more power?</h3><p>Move up to full web hosting or WordPress when you\'re ready.</p><a class="btn dark" href="/#hosting">See hosting</a></div></div>';
}
page_foot();
