/**
 * welcome.js
 * Contador animado de videos procesados en la página de inicio.
 */

const el = document.getElementById('dl-counter');
if (el) {
    const target   = 1_248_391 + Math.floor(Math.random() * 200);
    const duration = 1800; // ms

    function easeOut(t) {
        return 1 - Math.pow(1 - t, 3);
    }

    function tick(start, now) {
        const elapsed  = now - start;
        const progress = Math.min(elapsed / duration, 1);
        el.textContent = Math.round(easeOut(progress) * target).toLocaleString('es-MX');
        el.classList.add('counter-animate');
        if (progress < 1) requestAnimationFrame((ts) => tick(start, ts));
    }

    // Arranca solo cuando el elemento entra en pantalla.
    const observer = new IntersectionObserver((entries) => {
        if (entries[0].isIntersecting) {
            requestAnimationFrame((ts) => tick(ts, ts));
            observer.disconnect();
        }
    }, { threshold: 0.5 });

    observer.observe(el);
}
