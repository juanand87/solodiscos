@if($entry->status === 'album_details')
    @php($facts=json_decode($entry->body,true,512,JSON_THROW_ON_ERROR))
    <dl class="discogs-info-facts">
        @if(!empty($facts['year']))<dt>Año de la referencia</dt><dd>{{ $facts['year'] }}</dd>@endif
        @if(!empty($facts['genres']))<dt>Género</dt><dd>{{ implode(', ',$facts['genres']) }}</dd>@endif
        @if(!empty($facts['styles']))<dt>Estilo</dt><dd>{{ implode(', ',$facts['styles']) }}</dd>@endif
    </dl>
    @if(!empty($facts['tracks']))
        <h3>Lista de canciones</h3>
        <ol class="discogs-info-tracks" role="list">
            @foreach($facts['tracks'] as $track)
                <li><span>{{ $track['position'] }}</span><span>{{ $track['title'] }}</span><span>{{ $track['duration'] }}</span></li>
            @endforeach
        </ol>
        <small class="discogs-info-note">Las canciones pueden variar según la edición.</small>
    @endif
@else
    <div class="discogs-info-bio">
        @foreach(preg_split('/\R/u',$entry->body) as $line)
            @if(trim($line) !== '')<p>{{ $line }}</p>@endif
        @endforeach
    </div>
@endif
<p class="discogs-info-source"><small><a href="{{ $source }}">Data provided by Discogs</a></small></p>
