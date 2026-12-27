<figure class="grid items-center gap-6 sm:grid-cols-[1.2fr_1fr]">
    <x-art.certificate numbered class="h-auto w-full drop-shadow-md" />
    <figcaption>
        <div role="list" class="space-y-3 text-sm">
            @foreach ([id_label() => 'Permanent. It identifies you and never changes.', 'Category' => 'Your main role when the certificate was issued.', 'Verification code' => 'Identifies this one certificate.', 'QR code' => 'Opens the current status of the certificate.'] as $term => $meaning)
                <div role="listitem" class="flex gap-3"><span aria-hidden="true" class="flex size-6 shrink-0 items-center justify-center rounded-full bg-brand text-xs font-semibold text-white">{{ $loop->iteration }}</span><div><p class="font-semibold text-ink">{{ $term }}</p><p>{{ $meaning }}</p></div></div>
            @endforeach
        </div>
    </figcaption>
</figure>
