{{--
    Livewire 4 delivery of the lesson player script. Only included when Livewire is installed, because
    @assets is a Livewire directive. Livewire puts the block into <head> once per page: on the first render,
    and on a later Livewire update when the first player appears then. It also works outside Livewire
    components (Livewire injects it into any full HTML response).
--}}
@assets
@include('videocore::player.script')
@endassets
