<div id="app" class="pos-page-mount">
    <pos-app
        products-url="{{ route('app.pos.products', [], false) }}"
        categories-url="{{ route('app.pos.categories', [], false) }}"
        customers-url="{{ route('app.pos.customers.index', [], false) }}"
        provinces-url="{{ route('app.pos.locations.provinces', [], false) }}"
        sale-store="{{ route('app.pos.checkout', [], false) }}"
    ></pos-app>
</div>
