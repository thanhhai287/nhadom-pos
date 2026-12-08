<!-- Dropzone CSS -->
<link rel="stylesheet" href="{{ asset('css/dropzone.css') }}">
<!-- CoreUI, Brand Tokens & Bootstrap Icons (self-hosted via Vite) -->
@vite(['resources/sass/app.scss', 'resources/js/app.js'])
<link href="https://cdn.datatables.net/v/bs4/jszip-3.10.1/dt-1.13.5/b-2.4.1/b-html5-2.4.1/b-print-2.4.1/sl-1.7.0/datatables.min.css" rel="stylesheet">

@yield('third_party_stylesheets')

@livewireStyles

@stack('page_css')

<style>
    div.dataTables_wrapper div.dataTables_length select {
        width: 72px;
        min-height: 36px;
        display: inline-block;
    }
</style>
