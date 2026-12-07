<div id="app" style="margin-left: 0px; height: 100%;">
    <pos
        products_url="{{ route('app.pos.products', [], false) }}"
        categories_url="{{ route('app.pos.categories', [], false) }}"
        sale_store="{{ route('app.pos.checkout', [], false) }}"
    ></pos>
</div>
