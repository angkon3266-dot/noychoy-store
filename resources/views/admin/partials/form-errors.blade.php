{{-- Why a save was refused, in a page's own words. Used via @section('flash'),
     which also raises the red toast after a background submit. A page without
     a flash section gets the layout's plain list instead (27 Dec 2026), so no
     failed validate() is silent any more. --}}
@if($errors->any())
    <div class="m-4 rounded-md bg-red-50 border border-red-200 text-red-800 px-4 py-3 text-sm">
        <p class="font-medium">Not saved — please fix {{ $errors->count() === 1 ? 'this' : 'these' }} and try again:</p>
        <ul class="mt-1 list-disc pl-5 space-y-0.5">
            @foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    </div>
@endif
