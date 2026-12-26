<?php
// ============================================================
// Shared theme bootstrap (include FIRST inside <head>).
// - Sets data-theme before first paint (stored pref or OS) — no flash
// - Loads Inter font, Tabler icons, assets/theme.css, assets/theme.js
// Path prefix is computed from the current page depth, so the same
// include works from the project root and from role subfolders.
// ============================================================
$__theme_root = dirname(__DIR__);
$__theme_script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
$__theme_rel = $__theme_script ? substr($__theme_script, strlen($__theme_root)) : '';
$__theme_depth = max(0, substr_count(str_replace('\\', '/', (string)$__theme_rel), '/') - 1);
$__theme_base = str_repeat('../', $__theme_depth);
?>
<script>
try{var t=localStorage.getItem('mentra-theme');if(!t||t==='system'){t=window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';}document.documentElement.setAttribute('data-theme',t);}catch(e){document.documentElement.setAttribute('data-theme','light');}
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/tabler-icons.min.css">
<link rel="stylesheet" href="<?php echo $__theme_base; ?>assets/theme.css?v=20261226">
<script defer src="<?php echo $__theme_base; ?>assets/theme.js?v=20261226"></script>
