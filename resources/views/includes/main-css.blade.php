<!-- Dropzone CSS -->
<link rel="stylesheet" href="{{ asset('css/dropzone.css') }}">
<!-- CoreUI & Brand Tokens CSS (Be Vietnam Pro self-hosted via Vite) -->
@vite(['resources/sass/app.scss', 'resources/js/app.js'])
<link href="https://cdn.datatables.net/v/bs4/jszip-3.10.1/dt-1.13.5/b-2.4.1/b-html5-2.4.1/b-print-2.4.1/sl-1.7.0/datatables.min.css" rel="stylesheet">
<!-- Bootstrap Icons -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.5.0/font/bootstrap-icons.css">

@yield('third_party_stylesheets')

@livewireStyles

@stack('page_css')

<style>
    div.dataTables_wrapper div.dataTables_length select {
        width: 72px;
        min-height: 36px;
        display: inline-block;
    }
    .select2-container--default .select2-selection--single,
    .select2-container--default .select2-selection--multiple {
        background-color: var(--nd-surface, #ffffff);
        border: 1px solid var(--nd-border-strong, #cbd5e1);
        border-radius: var(--nd-radius-sm, 6px);
    }
    .select2-container .select2-selection--single,
    .select2-container .select2-selection--multiple {
        min-height: var(--nd-control-height, 44px);
    }
    .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 42px;
        color: var(--nd-text-primary, #0f172a);
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 42px;
    }
    .c-sidebar-nav::-webkit-scrollbar {
        width: 4px;
    }
    .c-sidebar-nav::-webkit-scrollbar-thumb {
        background: rgba(255, 255, 255, 0.2);
        border-radius: 999px;
    }
</style>
