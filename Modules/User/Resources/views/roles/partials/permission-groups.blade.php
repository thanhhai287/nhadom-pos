@php
    $permissionGroups = \Modules\User\Support\PermissionCatalog::groups();
    $selectedPermissions = collect($selectedPermissions ?? [])->map(fn ($p) => (string) $p)->all();
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom">
    <div>
        <label class="font-weight-bold mb-0">Phân quyền chi tiết theo nhóm nghiệp vụ <span class="text-danger">*</span></label>
        <div class="small text-muted">Tích "Chọn cả nhóm" trên từng thẻ để bật/tắt nhanh toàn bộ quyền của nhóm đó.</div>
    </div>
    <div class="custom-control custom-checkbox mt-2 mt-sm-0">
        <input type="checkbox" class="custom-control-input" id="select-all">
        <label class="custom-control-label font-weight-bold text-primary" for="select-all">Chọn tất cả quyền</label>
    </div>
</div>

<div class="row">
    @foreach($permissionGroups as $groupKey => $group)
        <div class="col-xl-4 col-md-6 mb-3">
            <div class="card h-100 border shadow-sm mb-0 js-permission-group-card" data-group="{{ $groupKey }}">
                <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center">
                    <strong class="text-dark small">
                        <i class="bi {{ $group['icon'] }} text-primary mr-1"></i> {{ $group['title'] }}
                    </strong>
                    <div class="custom-control custom-checkbox">
                        <input type="checkbox"
                               class="custom-control-input js-select-group"
                               id="select-group-{{ $groupKey }}"
                               data-group="{{ $groupKey }}">
                        <label class="custom-control-label small font-weight-bold text-primary"
                               for="select-group-{{ $groupKey }}">
                            Chọn cả nhóm
                        </label>
                    </div>
                </div>
                <div class="card-body py-2 px-3">
                    @foreach($group['permissions'] as $permName => $permLabel)
                        @php
                            $isChecked = in_array($permName, $selectedPermissions, true);
                        @endphp
                        <div class="custom-control custom-switch my-2">
                            <input type="checkbox"
                                   class="custom-control-input js-permission-checkbox"
                                   id="perm-{{ $permName }}"
                                   name="permissions[]"
                                   value="{{ $permName }}"
                                   data-group="{{ $groupKey }}"
                                   {{ $isChecked ? 'checked' : '' }}>
                            <label class="custom-control-label" for="perm-{{ $permName }}" title="{{ $permName }}">
                                {{ $permLabel }}
                            </label>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endforeach
</div>

@push('page_scripts')
    <script>
        $(document).ready(function () {
            function syncGroupAndGlobalCheckboxes() {
                var allTotal = $('.js-permission-checkbox').length;
                var allChecked = $('.js-permission-checkbox:checked').length;
                $('#select-all').prop('checked', allTotal > 0 && allTotal === allChecked);

                $('.js-select-group').each(function () {
                    var groupKey = $(this).data('group');
                    var $items = $('.js-permission-checkbox[data-group="' + groupKey + '"]');
                    var checkedCount = $items.filter(':checked').length;
                    $(this).prop('checked', $items.length > 0 && checkedCount === $items.length);
                });
            }

            $('#select-all').on('change', function () {
                var checked = $(this).is(':checked');
                $('.js-permission-checkbox, .js-select-group').prop('checked', checked);
            });

            $('.js-select-group').on('change', function () {
                var groupKey = $(this).data('group');
                var checked = $(this).is(':checked');
                $('.js-permission-checkbox[data-group="' + groupKey + '"]').prop('checked', checked);
                syncGroupAndGlobalCheckboxes();
            });

            $(document).on('change', '.js-permission-checkbox', function () {
                syncGroupAndGlobalCheckboxes();
            });

            syncGroupAndGlobalCheckboxes();
        });
    </script>
@endpush
