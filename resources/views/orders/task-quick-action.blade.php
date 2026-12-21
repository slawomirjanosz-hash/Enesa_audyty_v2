<form method="POST" action="{{ route('orders.tasks.update', [$order, $task]) }}">
    @csrf @method('PUT')
    <input type="hidden" name="title" value="{{ $task->title }}">
    <input type="hidden" name="description" value="{{ $task->description }}">
    <input type="hidden" name="assigned_to" value="{{ $task->assigned_to }}">
    <input type="hidden" name="due_date" value="{{ $task->due_date?->format('Y-m-d') }}">
    <button class="o-btn {{ $primary ?? false ? 'primary' : '' }}" name="status" value="{{ $nextStatus }}"><i class="ti {{ $actionIcon }}" aria-hidden="true"></i>{{ $actionLabel }}</button>
</form>
