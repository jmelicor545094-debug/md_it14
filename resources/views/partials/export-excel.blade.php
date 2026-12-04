<a class="button secondary no-print"
   href="{{ request()->url().'?'.http_build_query(array_diff_key($filters, array_flip(['print', 'export'])) + ['export' => 'xlsx']) }}"
   title="Export all rows matching the applied filters">Export Excel</a>
