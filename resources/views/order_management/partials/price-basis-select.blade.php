<select name="price_basis[]" class="form-select price-basis-field">
    <option value="">-- Select --</option>
    @foreach (\App\Support\SodaOrderPriceBasis::options() as $option)
        <option value="{{ $option }}" @selected(($selected ?? '') === $option)>{{ $option }}</option>
    @endforeach
</select>
