<form wire:submit.prevent="updateQuantity('{{ $cart_item->rowId }}', '{{ $cart_item->id }}')">
    <div class="input-group d-flex justify-content-between align-items-center">
        <div class="input-group-prepend">
            <button type="button" wire:click.prevent="decrement('{{ $cart_item->rowId }}', '{{ $cart_item->id }}')" class="btn btn-sm shadow-none">
                <i class="bi bi-dash-lg"></i>
            </button>
        </div>
        <input wire:model.defer="quantity.{{ $cart_item->rowId }}"
               wire:change="updateQuantity('{{ $cart_item->rowId }}', '{{ $cart_item->id }}')"
               style="min-width: 45px; max-width: 75px; color: #2f5cdb"
               type="number"
               class="form-control form-control-sm text-center"
               min="1">
        <div class="input-group-append">
            <button type="button" wire:click.prevent="increment('{{ $cart_item->rowId }}', '{{ $cart_item->id }}')" class="btn btn-sm shadow-none">
                <i class="bi bi-plus-lg" style="color: green;"></i>
            </button>
        </div>
    </div>
</form>
