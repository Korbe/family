{!! $name !!}: {!! $bubble !!}

{!! $actionText !!}:
{!! $actionUrl !!}

@foreach ($notes as $note)
{!! $note !!}
@endforeach

{!! config('app.name') !!}
