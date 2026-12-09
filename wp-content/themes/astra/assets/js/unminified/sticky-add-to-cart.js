(function () {

    // Triggers sticky add to cart on scroll.
    const astraStickyAddToCart = document.querySelector(".ast-sticky-add-to-cart");
    const addToCartButton = document.querySelector('.product .single_add_to_cart_button');

    if (astraStickyAddToCart && addToCartButton) {
        window.addEventListener("scroll", function () {
            // Read the position on every scroll — layout shifts after load (e.g. gallery slider init) make a cached offset stale.
            const buttonRect = addToCartButton.getBoundingClientRect();
            // A hidden or detached button reports a zero rect — keep the bar's current state instead of mis-toggling.
            if (!buttonRect.width && !buttonRect.height) {
                return;
            }
            const scrollOffset = buttonRect.top + window.scrollY;
            if (window.scrollY >= scrollOffset) {
                astraStickyAddToCart.classList.add('is-active');
            } else {
                astraStickyAddToCart.classList.remove('is-active');
            }
        })
    }

    // Smooth scrolls if select option button is active.
    const AstraSmoothScrollBtn = document.querySelector(".ast-sticky-add-to-cart-action-wrap .single_link_to_cart_button");
    const element = document.querySelector(".single_add_to_cart_button");

    if (AstraSmoothScrollBtn && element) {
        const headerOffset = 230;

        AstraSmoothScrollBtn.addEventListener('click', function (e) {
            e.preventDefault();
            const offsetPosition = element.getBoundingClientRect().top + window.scrollY - headerOffset;
            window.scrollTo({
                top: offsetPosition,
                behavior: "smooth"
            });
        });
    }

})();
