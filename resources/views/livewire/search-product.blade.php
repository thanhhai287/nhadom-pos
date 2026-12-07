<div class="position-relative">
    <div class="card mb-0 border-0 shadow-sm">
        <div class="card-body">
            <div class="form-group mb-0">
                <div class="input-group">
                    <div class="input-group-prepend">
                        <div class="input-group-text">
                            <i class="bi bi-search text-primary"></i>
                        </div>
                    </div>
                    <input wire:keydown.escape="resetQuery" wire:model.debounce.300ms="query" type="text" class="form-control" placeholder="Tìm tên sản phẩm, mã SP hoặc quét mã vạch...">
                </div>
            </div>
        </div>
    </div>

    <div wire:loading class="card position-absolute mt-1 border-0" style="z-index: 10;left: 0;right: 0;">
        <div class="card-body shadow">
            <div class="d-flex justify-content-center">
                <div class="spinner-border text-primary" role="status">
                    <span class="sr-only">Đang tìm...</span>
                </div>
            </div>
        </div>
    </div>

    @if(!empty($query))
        <div wire:click="resetQuery" class="position-fixed w-100 h-100" style="left: 0; top: 0; right: 0; bottom: 0;z-index: 9;"></div>
        @if($search_results->isNotEmpty())
            <div class="card position-absolute mt-1" style="z-index: 11;left: 0;right: 0;border: 0;">
                <div class="card-body shadow p-2">
                    <ul class="list-group list-group-flush">
                        @foreach($search_results as $result)
                            <li class="list-group-item list-group-item-action py-2">
                                <a wire:click.prevent="selectProduct({{ $result->id }})" wire:click="resetQuery" href="#" class="d-flex justify-content-between align-items-center text-decoration-none">
                                    <div>
                                        <strong>{{ $result->product_name }}</strong>
                                        @if($result->product_code)
                                            <span class="text-muted">| {{ $result->product_code }}</span>
                                        @endif
                                    </div>
                                    <span class="badge badge-light border">Tồn: {{ $result->formatted_stock }}</span>
                                </a>
                            </li>
                        @endforeach
                        @if($search_results->count() >= $how_many)
                            <li class="list-group-item list-group-item-action text-center">
                                <a wire:click.prevent="loadMore" class="btn btn-primary btn-sm" href="#">
                                    Xem thêm <i class="bi bi-arrow-down-circle"></i>
                                </a>
                            </li>
                        @endif
                    </ul>
                </div>
            </div>
        @else
            <div class="card position-absolute mt-1 border-0" style="z-index: 11;left: 0;right: 0;">
                <div class="card-body shadow">
                    <div class="alert alert-warning mb-0">
                        Không tìm thấy sản phẩm phù hợp...
                    </div>
                </div>
            </div>
        @endif
    @endif
</div>
