"use client";

import { useState } from "react";

type AdminPlantImagePreviewProps = {
  src?: string | null;
  alt: string;
  className?: string;
};

export function AdminPlantImagePreview({
  src,
  alt,
  className = "aspect-square",
}: AdminPlantImagePreviewProps) {
  const normalizedSrc = src?.trim() ?? "";
  const [failedSrc, setFailedSrc] = useState<string | null>(null);
  const hasError = normalizedSrc !== "" && failedSrc === normalizedSrc;

  return (
    <div className={`overflow-hidden rounded-3xl border bg-[var(--panel-soft)] ${className}`}>
      {normalizedSrc && !hasError ? (
        // eslint-disable-next-line @next/next/no-img-element
        <img
          src={normalizedSrc}
          alt={alt}
          className="h-full w-full object-cover"
          onError={() => setFailedSrc(normalizedSrc)}
        />
      ) : (
        <div className="flex h-full min-h-32 items-center justify-center px-4 text-center text-sm text-[var(--muted)]">
          {normalizedSrc ? "Slika nije dostupna" : "Nema slike"}
        </div>
      )}
    </div>
  );
}
