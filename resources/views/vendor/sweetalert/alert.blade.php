@if (config('sweetalert.alwaysLoadJS') === true && config('sweetalert.neverLoadJS') === false )
    <script src="{{ $cdn ?? asset('vendor/sweetalert/sweetalert.all.js')  }}"></script>
@endif
@if (Session::has('alert.config'))
    @php
        // SweetAlert2 hiển thị `title`, `html`, `footer` dưới dạng HTML. Nội dung toast thường chứa dữ liệu
        // người dùng nhập (tên sản phẩm, khách hàng, email...), nên chuyển sang dạng văn bản thuần
        // (`titleText`, `text`) để chặn chèn HTML/JS. Mã hóa JSON với JSON_HEX_* để không thoát được thẻ <script>.
        $ndSwalConfig = json_decode((string) Session::pull('alert.config'), true);
        $ndSwalConfig = is_array($ndSwalConfig) ? $ndSwalConfig : [];

        if (array_key_exists('title', $ndSwalConfig)) {
            $ndSwalConfig['titleText'] = is_scalar($ndSwalConfig['title']) ? (string) $ndSwalConfig['title'] : '';
            unset($ndSwalConfig['title']);
        }

        if (array_key_exists('html', $ndSwalConfig)) {
            $ndSwalConfig['text'] = is_scalar($ndSwalConfig['html']) ? strip_tags((string) $ndSwalConfig['html']) : '';
            unset($ndSwalConfig['html']);
        }

        unset($ndSwalConfig['footer']);
    @endphp
    @if(config('sweetalert.animation.enable'))
        <link rel="stylesheet" href="{{ config('sweetalert.animatecss') }}">
    @endif
    @if (config('sweetalert.alwaysLoadJS') === false && config('sweetalert.neverLoadJS') === false)
        <script src="{{ $cdn ?? asset('vendor/sweetalert/sweetalert.all.js')  }}"></script>
    @endif
    <script>
        Swal.fire({!! json_encode($ndSwalConfig ?: new \stdClass(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!});
    </script>
@endif
