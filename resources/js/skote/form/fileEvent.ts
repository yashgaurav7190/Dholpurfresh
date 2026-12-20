import type { ChangeEvent } from "react";

/**
 * Wraps a File from <FileDropzone> as the change event older screens'
 * handlers expect, so their own validation keeps running.
 */
export function asFileEvent(file: File | null): ChangeEvent<HTMLInputElement> {
  return { target: { files: file ? [file] : null, value: "" } } as unknown as ChangeEvent<HTMLInputElement>;
}
