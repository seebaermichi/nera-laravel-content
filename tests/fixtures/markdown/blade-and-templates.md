Blade wird nie ausgeführt: {{ config('app.key') }} und {!! $html !!} bleiben Text.

@php echo 'x'; @endphp

@include('secrets') und <x-nera::content page="imprint" /> auch.

```blade
{{ $page->meta('title') }}
```
