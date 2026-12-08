@extends('layouts.app')

@section('title', 'Nhật ký hoạt động')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Nhật ký hoạt động</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid py-3">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white font-weight-bold">
                <i class="bi bi-clock-history mr-1"></i> Bộ lọc nhật ký hoạt động
            </div>
            <div class="card-body">
                <form method="GET" action="{{ route('activity-logs.index') }}">
                    <div class="form-row align-items-end">
                        <div class="col-md-3 mb-2">
                            <label for="filter_user_id">Người thực hiện</label>
                            <select name="user_id" id="filter_user_id" class="form-control">
                                <option value="">-- Tất cả người dùng --</option>
                                @foreach($users as $userOption)
                                    <option value="{{ $userOption->id }}" {{ (string) $filters['user_id'] === (string) $userOption->id ? 'selected' : '' }}>
                                        {{ $userOption->name }} ({{ $userOption->email }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-3 mb-2">
                            <label for="filter_subject_type">Loại đối tượng</label>
                            <select name="subject_type" id="filter_subject_type" class="form-control">
                                <option value="">-- Tất cả đối tượng --</option>
                                @foreach($subjectTypeMap as $typeKey => $typeInfo)
                                    <option value="{{ $typeKey }}" {{ $filters['subject_type'] === $typeKey ? 'selected' : '' }}>
                                        {{ $typeInfo['label'] }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-2 mb-2">
                            <label for="filter_start_date">Từ ngày</label>
                            <input type="date" name="start_date" id="filter_start_date" class="form-control" value="{{ $filters['start_date'] }}">
                        </div>

                        <div class="col-md-2 mb-2">
                            <label for="filter_end_date">Đến ngày</label>
                            <input type="date" name="end_date" id="filter_end_date" class="form-control" value="{{ $filters['end_date'] }}">
                        </div>

                        <div class="col-md-2 mb-2 d-flex" style="gap: 6px;">
                            <button type="submit" class="btn btn-primary flex-grow-1">
                                <i class="bi bi-funnel mr-1"></i>Lọc
                            </button>
                            <a href="{{ route('activity-logs.index') }}" class="btn btn-outline-secondary">
                                Đặt lại
                            </a>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="font-weight-bold">Danh sách thao tác hệ thống</span>
                <span class="text-muted small">Tổng {{ $activities->total() }} bản ghi</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-striped mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th style="width: 155px;">Thời gian</th>
                                <th style="width: 190px;">Người thực hiện</th>
                                <th style="width: 120px;">Thao tác</th>
                                <th style="width: 220px;">Đối tượng</th>
                                <th>Chi tiết thay đổi (Cũ → Mới)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                $formatActivityVal = static function (string $key, $val) use ($monetaryAttributes): string {
                                    if ($val === null || $val === '') {
                                        return '(trống)';
                                    }
                                    if (is_bool($val)) {
                                        return $val ? 'Có' : 'Không';
                                    }
                                    if (in_array($key, $monetaryAttributes, true) && is_numeric($val)) {
                                        return format_currency((float) $val);
                                    }
                                    if (is_array($val)) {
                                        return json_encode($val, JSON_UNESCAPED_UNICODE);
                                    }
                                    return (string) $val;
                                };
                            @endphp

                            @forelse($activities as $activity)
                                @php
                                    $props = $activity->properties ? $activity->properties->toArray() : [];
                                    $hiddenAttrKeys = array_flip($hiddenAttributes ?? []);
                                    $newAttrs = array_diff_key((array) ($props['attributes'] ?? []), $hiddenAttrKeys);
                                    $oldAttrs = array_diff_key((array) ($props['old'] ?? []), $hiddenAttrKeys);
                                    $eventKey = (string) ($activity->event ?? $activity->description);
                                    $eventText = $eventLabels[$eventKey] ?? $eventKey;
                                    $badgeClass = match ($eventKey) {
                                        'created' => 'badge-success',
                                        'updated' => 'badge-warning',
                                        'deleted' => 'badge-danger',
                                        default => 'badge-secondary',
                                    };
                                    $subjectLabel = $classToLabel[$activity->subject_type] ?? class_basename((string) $activity->subject_type);
                                    $subjectTitle = $newAttrs['product_name']
                                        ?? $oldAttrs['product_name']
                                        ?? $newAttrs['reference']
                                        ?? $oldAttrs['reference']
                                        ?? $newAttrs['customer_name']
                                        ?? $oldAttrs['customer_name']
                                        ?? $newAttrs['name']
                                        ?? $oldAttrs['name']
                                        ?? ('#' . $activity->subject_id);
                                @endphp
                                <tr>
                                    <td class="align-middle text-nowrap">
                                        {{ optional($activity->created_at)->format('d/m/Y H:i:s') }}
                                    </td>
                                    <td class="align-middle">
                                        @if($activity->causer)
                                            <div class="font-weight-bold">{{ $activity->causer->name }}</div>
                                            <div class="small text-muted">{{ $activity->causer->email }}</div>
                                        @else
                                            <span class="text-muted">Hệ thống</span>
                                        @endif
                                    </td>
                                    <td class="align-middle">
                                        <span class="badge {{ $badgeClass }} px-2 py-1">{{ $eventText }}</span>
                                    </td>
                                    <td class="align-middle">
                                        <div class="font-weight-bold">{{ $subjectLabel }} #{{ $activity->subject_id }}</div>
                                        <div class="small text-muted">{{ $subjectTitle }}</div>
                                    </td>
                                    <td class="align-middle">
                                        @if($eventKey === 'updated' && !empty($newAttrs))
                                            <ul class="list-unstyled mb-0 small">
                                                @foreach($newAttrs as $attrKey => $newValue)
                                                    @php
                                                        $label = $attributeLabels[$attrKey] ?? $attrKey;
                                                        $oldValue = $oldAttrs[$attrKey] ?? null;
                                                    @endphp
                                                    <li class="py-1">
                                                        <strong>{{ $label }}:</strong>
                                                        <span class="text-danger">{{ $formatActivityVal($attrKey, $oldValue) }}</span>
                                                        <i class="bi bi-arrow-right mx-1 text-muted"></i>
                                                        <span class="text-success font-weight-bold">{{ $formatActivityVal($attrKey, $newValue) }}</span>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @elseif($eventKey === 'created' && !empty($newAttrs))
                                            <div class="small">
                                                @foreach($newAttrs as $attrKey => $newValue)
                                                    <span class="d-inline-block mr-3">
                                                        <strong>{{ $attributeLabels[$attrKey] ?? $attrKey }}:</strong>
                                                        {{ $formatActivityVal($attrKey, $newValue) }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        @elseif($eventKey === 'deleted' && !empty($oldAttrs))
                                            <div class="small text-muted">
                                                @foreach($oldAttrs as $attrKey => $oldValue)
                                                    <span class="d-inline-block mr-3">
                                                        <strong>{{ $attributeLabels[$attrKey] ?? $attrKey }}:</strong>
                                                        {{ $formatActivityVal($attrKey, $oldValue) }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-muted small">Không có dữ liệu chi tiết</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">
                                        Chưa có nhật ký hoạt động nào phù hợp với bộ lọc.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($activities->hasPages())
                <div class="card-footer bg-white">
                    {{ $activities->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
