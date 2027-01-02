// Google Tag Manager with Consent Mode v2. The server adds this file only after the visitor accepted
// (see Analytics.php). It is Google's own snippet, moved into a file because inline scripts are refused.
const id = document.querySelector('meta[name="gtm-container"]')?.content;

if (id) {
    // The page before this one can be a profile, a verification or a password link. Google gets only the site's name.
    const from = document.referrer;
    if (from.startsWith(`${location.origin}/`)) {
        Object.defineProperty(document, 'referrer', { configurable: true, get: () => `${location.origin}/` });
    }

    window.dataLayer = window.dataLayer || [];
    window.gtag = function gtag() {
        window.dataLayer.push(arguments); // Google needs the "arguments" object itself
    };

    window.gtag('consent', 'default', { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'denied' });
    window.gtag('set', 'ads_data_redaction', true);
    // The visitor accepted statistics, never advertising.
    window.gtag('consent', 'update', { analytics_storage: 'granted' });

    window.dataLayer.push({ 'gtm.start': new Date().getTime(), event: 'gtm.js' });
    const script = document.createElement('script');
    script.async = true;
    script.src = `https://www.googletagmanager.com/gtm.js?id=${encodeURIComponent(id)}`;
    document.head.append(script);

    // Buttons with a name: in Tag Manager, the event "button_click" with the variable "button_name".
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-track]');
        if (button) window.dataLayer.push({ event: 'button_click', button_name: button.dataset.track });
    });
}
