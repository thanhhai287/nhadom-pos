<script>
    document.addEventListener('DOMContentLoaded', function () {
        var provinceSelect = document.getElementById('province_code');
        var wardSelect = document.getElementById('ward_code');
        if (!provinceSelect || !wardSelect) {
            return;
        }

        provinceSelect.addEventListener('change', function () {
            var code = provinceSelect.value;
            wardSelect.innerHTML = '<option value="">-- Chọn Xã / Phường / Đặc khu --</option>';

            if (!code) {
                return;
            }

            fetch('/app/pos/locations/provinces/' + encodeURIComponent(code) + '/wards', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            })
                .then(function (res) {
                    if (!res.ok) {
                        throw new Error('HTTP ' + res.status);
                    }
                    return res.json();
                })
                .then(function (payload) {
                    var list = Array.isArray(payload.data) ? payload.data : [];
                    list.forEach(function (ward) {
                        var option = document.createElement('option');
                        option.value = ward.code;
                        option.textContent = ward.name;
                        wardSelect.appendChild(option);
                    });
                })
                .catch(function () {
                    // Keep empty ward select on network error
                });
        });
    });
</script>
