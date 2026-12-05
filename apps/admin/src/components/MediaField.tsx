import { useRef, useState } from "react";
import { ImagePlus, X } from "lucide-react";
import { ApiError } from "@/api/client";
import { useUploadMedia } from "@/api/hooks";
import type { MediaFile } from "@/api/types";
import { ErrorText } from "./ui";

interface MediaFieldProps {
  value: { id: number; url: string } | null;
  onChange: (v: { id: number; url: string } | null) => void;
}

/** Upload-on-select image picker — stores the media id in the form. */
export function MediaField({ value, onChange }: MediaFieldProps) {
  const inputRef = useRef<HTMLInputElement>(null);
  const upload = useUploadMedia();
  const [error, setError] = useState<string | null>(null);

  const pick = async (file: File | undefined) => {
    if (!file) return;
    setError(null);
    try {
      const media: MediaFile = await upload.mutateAsync(file);
      onChange({ id: media.id, url: media.urls.md });
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Upload failed.");
    } finally {
      if (inputRef.current) inputRef.current.value = "";
    }
  };

  return (
    <div>
      <input
        ref={inputRef}
        type="file"
        accept="image/jpeg,image/png,image/webp,image/gif"
        className="hidden"
        onChange={(e) => {
          void pick(e.target.files?.[0]);
        }}
      />
      {value ? (
        <div className="relative inline-block">
          <img
            src={value.url}
            alt="Selected media"
            className="h-24 w-40 rounded-(--radius-md) border border-(--color-border) object-cover"
          />
          <button
            type="button"
            aria-label="Remove image"
            onClick={() => {
              onChange(null);
            }}
            className="absolute -right-2 -top-2 rounded-full bg-(--color-danger) p-1 text-white shadow"
          >
            <X className="h-3 w-3" />
          </button>
        </div>
      ) : (
        <button
          type="button"
          disabled={upload.isPending}
          onClick={() => inputRef.current?.click()}
          className="flex h-24 w-40 flex-col items-center justify-center gap-1 rounded-(--radius-md) border border-dashed border-(--color-border) text-xs text-(--color-text-muted) hover:border-(--color-admin-accent) hover:text-(--color-admin-accent) disabled:opacity-50"
        >
          <ImagePlus className="h-5 w-5" />
          {upload.isPending ? "Uploading…" : "Upload image"}
        </button>
      )}
      <ErrorText>{error}</ErrorText>
    </div>
  );
}
