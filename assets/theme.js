/* Mentra theme toggle: Light / Dark / System cycle, persisted in localStorage.
   Applies instantly (no reload) by switching data-theme on <html>.
   The inline bootstrap in includes/theme-head.php sets the initial value pre-paint. */
(function () {
    function pref() {
        try { return localStorage.getItem("mentra-theme") || "system"; }
        catch (e) { return "system"; }
    }
    function systemTheme() {
        return window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light";
    }
    function apply(p) {
        var eff = p === "system" ? systemTheme() : p;
        document.documentElement.setAttribute("data-theme", eff);
        var label = p.charAt(0).toUpperCase() + p.slice(1);
        document.querySelectorAll("[data-theme-label]").forEach(function (el) {
            el.textContent = label;
        });
        document.querySelectorAll("[data-theme-toggle]").forEach(function (b) {
            b.title = "Theme: " + label + " (click to change)";
        });
    }
    function setPref(p) {
        try { localStorage.setItem("mentra-theme", p); } catch (e) {}
        apply(p);
    }
    document.querySelectorAll("[data-theme-toggle]").forEach(function (btn) {
        btn.addEventListener("click", function () {
            var p = pref();
            var next = p === "system" ? "light" : (p === "light" ? "dark" : "system");
            setPref(next);
        });
    });
    var mq = window.matchMedia("(prefers-color-scheme: dark)");
    function onSystemChange() { if (pref() === "system") apply("system"); }
    if (mq.addEventListener) mq.addEventListener("change", onSystemChange);
    else if (mq.addListener) mq.addListener(onSystemChange);
    apply(pref());
})();
