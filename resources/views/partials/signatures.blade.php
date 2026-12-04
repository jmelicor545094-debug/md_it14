<section class="print-only signature-block" aria-label="Document signatures">
    @foreach(['Prepared by','Checked by','Approved by'] as $label)
        <div><strong>{{ $label }}</strong><span>Name</span><span>Date</span></div>
    @endforeach
</section>
