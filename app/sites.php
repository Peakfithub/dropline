<?php
/* Website data: starter designs, allowed sections, and cleanup of everything members save. */
if (!defined('DROPLINE')) exit;

const THEMES = [
    'electric' => ['name' => 'Electric',  'bg' => '#ffffff', 'ink' => '#0f172a', 'muted' => '#475569', 'accent' => '#2563eb', 'accent2' => '#22d3ee', 'band' => '#eff6ff', 'dark' => '#0f172a'],
    'midnight' => ['name' => 'Midnight',  'bg' => '#0b1120', 'ink' => '#e2e8f0', 'muted' => '#94a3b8', 'accent' => '#38bdf8', 'accent2' => '#a78bfa', 'band' => '#111a2e', 'dark' => '#020617'],
    'forest'   => ['name' => 'Forest',    'bg' => '#fbfaf6', 'ink' => '#1c2a22', 'muted' => '#52615a', 'accent' => '#2f7d4f', 'accent2' => '#c4a35a', 'band' => '#eef3ec', 'dark' => '#1c2a22'],
    'sunrise'  => ['name' => 'Sunrise',   'bg' => '#fffaf5', 'ink' => '#2b1d16', 'muted' => '#6b5a50', 'accent' => '#e2552d', 'accent2' => '#f4a340', 'band' => '#fdf0e6', 'dark' => '#2b1d16'],
    'graphite' => ['name' => 'Graphite',  'bg' => '#ffffff', 'ink' => '#111111', 'muted' => '#555555', 'accent' => '#111111', 'accent2' => '#888888', 'band' => '#f3f3f3', 'dark' => '#111111'],
    'rose'     => ['name' => 'Rose',      'bg' => '#fffbfc', 'ink' => '#2a1720', 'muted' => '#6e5560', 'accent' => '#c8326e', 'accent2' => '#7c3aed', 'band' => '#fcebf1', 'dark' => '#2a1720'],
];
const FONTS = [
    'modern'   => ['name' => 'Modern',   'head' => 'Montserrat', 'body' => 'Inter',      'url' => 'family=Montserrat:wght@700;800&family=Inter:wght@400;600'],
    'classic'  => ['name' => 'Classic',  'head' => 'Playfair Display', 'body' => 'Source Sans 3', 'url' => 'family=Playfair+Display:wght@600;700&family=Source+Sans+3:wght@400;600'],
    'friendly' => ['name' => 'Friendly', 'head' => 'Poppins',    'body' => 'Nunito',     'url' => 'family=Poppins:wght@600;700&family=Nunito:wght@400;600'],
];
const SECTION_TYPES = ['hero', 'about', 'services', 'gallery', 'cta', 'text', 'contact'];
const RESERVED_SLUGS = ['admin', 'account', 'api', 'app', 's', 'www', 'mail', 'dropline', 'support', 'help', 'login', 'signup', 'uploads', 'assets', 'static', 'cpanel', 'webmail', 'root', 'test'];

function starter_templates() {
    return [
        'business' => ['label' => 'Business', 'about' => 'For shops, services and local businesses'],
        'portfolio' => ['label' => 'Portfolio', 'about' => 'Show off your work with a gallery'],
        'personal' => ['label' => 'Personal', 'about' => 'A simple page about you or your project'],
    ];
}

function starter_site($kind, $title) {
    $t = $title !== '' ? $title : 'My website';
    if ($kind === 'portfolio') {
        $sections = [
            ['type' => 'hero', 'heading' => $t, 'text' => 'Design, photography and creative projects.', 'button_text' => 'See my work', 'button_link' => '#gallery', 'image' => ''],
            ['type' => 'gallery', 'heading' => 'Selected work', 'images' => []],
            ['type' => 'about', 'heading' => 'About me', 'text' => 'Tell visitors who you are, what you make and what kind of projects you love.', 'image' => ''],
            ['type' => 'contact', 'heading' => 'Work with me', 'text' => 'Have a project in mind? Get in touch.', 'email' => '', 'phone' => '', 'address' => ''],
        ];
        $theme = 'graphite'; $font = 'modern';
    } elseif ($kind === 'personal') {
        $sections = [
            ['type' => 'hero', 'heading' => $t, 'text' => 'Welcome to my corner of the web.', 'button_text' => 'Get in touch', 'button_link' => '#contact', 'image' => ''],
            ['type' => 'text', 'heading' => 'Hello!', 'text' => "Write a few lines about yourself, your interests or what this site is for.\n\nYou can add more sections from the editor."],
            ['type' => 'contact', 'heading' => 'Say hello', 'text' => '', 'email' => '', 'phone' => '', 'address' => ''],
        ];
        $theme = 'rose'; $font = 'friendly';
    } else {
        $sections = [
            ['type' => 'hero', 'heading' => $t, 'text' => 'Quality service for our community. Tell visitors what you do in one sentence.', 'button_text' => 'Contact us', 'button_link' => '#contact', 'image' => ''],
            ['type' => 'services', 'heading' => 'What we do', 'items' => [
                ['title' => 'Service one', 'text' => 'Describe your first service in a sentence or two.'],
                ['title' => 'Service two', 'text' => 'Describe your second service in a sentence or two.'],
                ['title' => 'Service three', 'text' => 'Describe your third service in a sentence or two.'],
            ]],
            ['type' => 'about', 'heading' => 'About us', 'text' => 'Share your story, your experience and what makes your business different.', 'image' => ''],
            ['type' => 'cta', 'heading' => 'Ready to get started?', 'text' => 'Call or email us today.', 'button_text' => 'Get in touch', 'button_link' => '#contact'],
            ['type' => 'contact', 'heading' => 'Contact', 'text' => '', 'email' => '', 'phone' => '', 'address' => ''],
        ];
        $theme = 'electric'; $font = 'modern';
    }
    return ['title' => $t, 'tagline' => '', 'theme' => $theme, 'font' => $font, 'description' => '', 'sections' => $sections];
}

function blank_section($type) {
    switch ($type) {
        case 'hero': return ['type' => 'hero', 'heading' => 'Big headline', 'text' => 'A short line about this page.', 'button_text' => 'Learn more', 'button_link' => '#', 'image' => ''];
        case 'about': return ['type' => 'about', 'heading' => 'About', 'text' => 'Write something about yourself or your business.', 'image' => ''];
        case 'services': return ['type' => 'services', 'heading' => 'Services', 'items' => [['title' => 'Item', 'text' => 'Describe it here.']]];
        case 'gallery': return ['type' => 'gallery', 'heading' => 'Gallery', 'images' => []];
        case 'cta': return ['type' => 'cta', 'heading' => 'Call to action', 'text' => 'Tell visitors what to do next.', 'button_text' => 'Get started', 'button_link' => '#contact'];
        case 'text': return ['type' => 'text', 'heading' => 'Heading', 'text' => 'Your text here.'];
        case 'contact': return ['type' => 'contact', 'heading' => 'Contact', 'text' => '', 'email' => '', 'phone' => '', 'address' => ''];
    }
    return null;
}

/* ---------- Cleanup ---------- */
function clean_text($s, $max) {
    if (!is_string($s)) return '';
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
    if ($s === null) return '';
    $s = trim(str_replace("\r\n", "\n", $s));
    return mb_substr($s, 0, $max, 'UTF-8');
}
function clean_link($s) {
    $s = clean_text($s, 300);
    if ($s === '') return '';
    if (preg_match('~^#[A-Za-z0-9_-]*$~', $s)) return $s;
    if (preg_match('~^(https?://|mailto:|tel:)[^\s<>"\'`]+$~i', $s)) return $s;
    if (preg_match('~^[a-z0-9.-]+\.[a-z]{2,}(/[^\s<>"\'`]*)?$~i', $s)) return 'https://' . $s;
    return '';
}
function clean_image($s) {
    $s = clean_text($s, 300);
    if (preg_match('~^/uploads/[a-f0-9]{24}\.(jpg|png|webp|gif)$~', $s)) return $s;
    if (preg_match('~^https://[^\s<>"\'`]+$~i', $s)) return $s;
    return '';
}
function clean_email($s) { $s = clean_text($s, 190); return ($s === '' || valid_email($s)) ? $s : ''; }

function normalize_site($in) {
    if (!is_array($in)) $in = [];
    $out = [
        'title' => clean_text($in['title'] ?? '', 80) ?: 'My website',
        'tagline' => clean_text($in['tagline'] ?? '', 120),
        'theme' => isset(THEMES[$in['theme'] ?? '']) ? $in['theme'] : 'electric',
        'font' => isset(FONTS[$in['font'] ?? '']) ? $in['font'] : 'modern',
        'description' => clean_text($in['description'] ?? '', 200),
        'sections' => [],
    ];
    $secs = is_array($in['sections'] ?? null) ? array_slice(array_values($in['sections']), 0, 20) : [];
    foreach ($secs as $s) {
        if (!is_array($s) || !in_array($s['type'] ?? '', SECTION_TYPES, true)) continue;
        $type = $s['type'];
        $c = ['type' => $type, 'heading' => clean_text($s['heading'] ?? '', 120)];
        if (in_array($type, ['hero', 'about', 'cta', 'text', 'contact'], true)) $c['text'] = clean_text($s['text'] ?? '', 2000);
        if (in_array($type, ['hero', 'cta'], true)) { $c['button_text'] = clean_text($s['button_text'] ?? '', 40); $c['button_link'] = clean_link($s['button_link'] ?? ''); }
        if (in_array($type, ['hero', 'about'], true)) $c['image'] = clean_image($s['image'] ?? '');
        if ($type === 'services') {
            $c['items'] = [];
            foreach (array_slice(is_array($s['items'] ?? null) ? $s['items'] : [], 0, 12) as $it) {
                if (!is_array($it)) continue;
                $c['items'][] = ['title' => clean_text($it['title'] ?? '', 80), 'text' => clean_text($it['text'] ?? '', 500)];
            }
        }
        if ($type === 'gallery') {
            $c['images'] = [];
            foreach (array_slice(is_array($s['images'] ?? null) ? $s['images'] : [], 0, 12) as $im) {
                $im = clean_image($im);
                if ($im !== '') $c['images'][] = $im;
            }
        }
        if ($type === 'contact') {
            $c['email'] = clean_email($s['email'] ?? '');
            $c['phone'] = clean_text($s['phone'] ?? '', 40);
            $c['address'] = clean_text($s['address'] ?? '', 200);
        }
        $out['sections'][] = $c;
    }
    return $out;
}

function slug_problem($slug) {
    if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{1,38}[a-z0-9])$/', $slug)) return 'Use 3 to 40 lowercase letters, numbers or hyphens (no hyphen at the start or end).';
    if (strpos($slug, '--') !== false) return 'Avoid double hyphens.';
    if (in_array($slug, RESERVED_SLUGS, true)) return 'That address is reserved. Please choose another.';
    return null;
}
function slug_taken($slug, $except_id = 0) {
    return (bool)q('SELECT 1 FROM sites WHERE slug = ? AND id != ?', [$slug, $except_id])->fetchColumn();
}
function suggest_slug($title) {
    $s = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $title), '-'));
    $s = substr($s, 0, 30) ?: 'site';
    if (strlen($s) < 3) $s .= '-site';
    $base = $s; $i = 2;
    while (slug_problem($s) || slug_taken($s)) { $s = $base . '-' . $i++; if ($i > 500) { $s = 'site-' . bin2hex(random_bytes(3)); break; } }
    return $s;
}
function user_site($uid) { return q('SELECT * FROM sites WHERE user_id = ? ORDER BY id LIMIT 1', [$uid])->fetch(); }
function site_url($slug) { return '/s/' . rawurlencode($slug); }
