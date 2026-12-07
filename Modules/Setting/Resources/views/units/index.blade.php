@extends('layouts.app')

@section('title', 'Đơn vị tính')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Trang chủ</a></li>
        <li class="breadcrumb-item active">Đơn vị tính</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid mt-3 mb-4">
        <div class="row">
            <div class="col-12">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <a href="{{ route('units.create') }}" class="btn btn-primary">
                            <i class="bi bi-plus-lg"></i> Thêm đơn vị tính
                        </a>

                        <hr>

                        <div class="table-responsive">
                            <table class="table table-bordered mb-0 text-center" id="data-table">
                                <thead>
                                <tr>
                                    <th class="align-middle">#</th>
                                    <th class="align-middle">Tên đơn vị</th>
                                    <th class="align-middle">Ký hiệu viết tắt</th>
                                    <th class="align-middle">Phép tính</th>
                                    <th class="align-middle">Hệ số quy đổi</th>
                                    <th class="align-middle">Thao tác</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach($units as $key => $unit)
                                    <tr>
                                        <td class="align-middle">{{ $key + 1 }}</td>
                                        <td class="align-middle">{{ $unit->name }}</td>
                                        <td class="align-middle">{{ $unit->short_name }}</td>
                                        <td class="align-middle">{{ $unit->operator }}</td>
                                        <td class="align-middle">{{ $unit->operation_value }}</td>
                                        <td class="align-middle">
                                            <div class="btn-group dropleft nd-actions-dropdown">
                                                <button type="button" class="nd-actions-trigger" data-toggle="dropdown" aria-expanded="false" aria-label="Thao tác">
                                                    <i class="bi bi-three-dots-vertical"></i>
                                                </button>
                                                <div class="dropdown-menu dropdown-menu-right">
                                                    <a href="{{ route('units.edit', $unit) }}" class="dropdown-item">
                                                        <i class="bi bi-pencil text-primary"></i> Chỉnh sửa
                                                    </a>
                                                    <button type="button" class="dropdown-item text-danger" onclick="
                                                        event.preventDefault();
                                                        if (confirm('Bạn có chắc chắn muốn xóa đơn vị tính này?')) {
                                                            document.getElementById('destroy{{ $unit->id }}').submit();
                                                        }">
                                                        <i class="bi bi-trash text-danger"></i> Xóa đơn vị
                                                    </button>
                                                    <form id="destroy{{ $unit->id }}" class="d-none" action="{{ route('units.destroy', $unit) }}" method="POST">
                                                        @csrf
                                                        @method('delete')
                                                    </form>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('page_scripts')
    <script>
        $(function () {
            $('#data-table').DataTable({
                language: {
                    url: '/js/datatables-vi.json'
                },
                dom: "<'row align-items-center mb-2'<'col-sm-12 col-md-3 mb-2 mb-md-0'l><'col-sm-12 col-md-5 mb-2 mb-md-0'B><'col-sm-12 col-md-4'f>><'nd-table-scroll'tr><'row align-items-center mt-2'<'col-sm-12 col-md-5 mb-2 mb-md-0'i><'col-sm-12 col-md-7'p>>",
                buttons: [
                    { extend: 'excel', text: '<i class="bi bi-file-earmark-excel-fill"></i> Xuất Excel' },
                    { extend: 'csv', text: '<i class="bi bi-file-earmark-spreadsheet"></i> Xuất CSV' },
                    {
                        extend: 'print',
                        text: '<i class="bi bi-printer-fill"></i> In',
                        title: 'Danh sách đơn vị tính',
                        exportOptions: {
                            columns: [0, 1, 2, 3, 4]
                        }
                    }
                ],
                ordering: false
            });
        });
    </script>
@endpush
