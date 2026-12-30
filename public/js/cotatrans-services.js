// Accueil : entrée des services au défilement (GSAP). Sans JS ou en « animations réduites », tout reste visible.
(function () {
    var ctx;
    function lancer() {
        if (ctx) { ctx.revert(); ctx = null; }
        var zone = document.querySelector('[data-services]');
        if (!zone || !window.gsap || !window.ScrollTrigger) return;
        gsap.registerPlugin(ScrollTrigger);
        ctx = gsap.matchMedia();
        ctx.add('(prefers-reduced-motion: no-preference)', function () {
            // Déjà à l'écran : on ne fait pas clignoter ce que la personne lit.
            var cartes = gsap.utils.toArray('[data-service]', zone).filter(function (c) { return c.getBoundingClientRect().top > innerHeight * .9; });
            if (!cartes.length) return;
            // Seulement un glissement : jamais d'écran vide, même en défilant très vite sur téléphone.
            gsap.set(cartes, { y: 36 });
            ScrollTrigger.batch(cartes, {
                start: 'top bottom', once: true,
                onEnter: function (lot) { gsap.to(lot, { y: 0, duration: .5, ease: 'power3.out', stagger: .08, clearProps: 'all' }); }
            });
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', lancer); else lancer();
    document.addEventListener('livewire:navigated', lancer);
})();
