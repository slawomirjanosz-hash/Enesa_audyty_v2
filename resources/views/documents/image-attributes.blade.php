@if($imageFormat = $imageDocument->imagePreviewFormat())
data-image-preview data-image-title="{{ $imageDocument->original_filename }}" data-image-format="{{ $imageFormat }}"
@if(in_array($imageFormat, ['tiff', 'heic'], true)) data-image-source="{{ $imagePreviewUrl }}" @endif
@endif
