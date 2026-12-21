@foreach($newMessages->sortByDesc('id') as $message)
    @include('orders.message-item')
@endforeach
