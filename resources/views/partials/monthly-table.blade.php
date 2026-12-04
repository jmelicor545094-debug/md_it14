<details><summary>Monthly figures · {{ $year }}</summary><div class="table-wrap"><table><thead><tr><th>Month</th><th class="num">In</th><th class="num">Out</th><th class="num">Net</th></tr></thead><tbody>
@foreach($months as $row)<tr><th>{{ $row['label'] }}</th>@foreach(['in','out','net'] as $key)<td class="num">{{ number_format($row[$key]) }}</td>@endforeach</tr>@endforeach
</tbody></table></div></details>
