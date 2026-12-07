<div id="app" class="pos-page-mount">
    <pos-app
        products-url="{{ route('app.pos.products', [], false) }}"
        categories-url="{{ route('app.pos.categories', [], false) }}"
        sale-store="{{ route('app.pos.checkout', [], false) }}"
    ></pos-app>
</div>
