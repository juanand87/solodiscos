<div class="table-wrap">
    <table>
        <thead><tr><th>Posición</th><th>Jugador</th><th>Puntos</th></tr></thead>
        <tbody>
        @forelse($ranking as $row)
            <tr><td>{{ $row->position ?? ($ranking->firstItem() + $loop->index) }}</td><td>{{ $row->name }}</td><td>{{ number_format($row->points,0,',','.') }}</td></tr>
        @empty
            <tr><td colspan="3">Todavía no hay puntajes para este mes.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
{{ $ranking->links('pagination') }}
