<div class="table-wrap">
    <table>
        <thead><tr><th>Puesto</th><th>Artista del CSV</th><th>Nombre actual</th><th>Revisión</th></tr></thead>
        <tbody>
            @foreach($ranking as $rank)
                <tr><td>{{ $rank->ranking }}</td><td>{{ $rank->artist }}</td><td>{{ $rank->current_artist }}</td><td>{{ $rank->note ?? '—' }}</td></tr>
            @endforeach
        </tbody>
    </table>
</div>
