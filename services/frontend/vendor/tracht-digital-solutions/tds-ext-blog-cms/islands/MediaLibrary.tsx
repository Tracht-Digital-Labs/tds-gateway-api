import { useState } from "react";
import { Alert, ConfirmDialog, Spinner, toast } from "@tracht-digital-labs/tds-shared/components";
import { apiFetch, describeFailure, describeFailureFrom, sendJson } from "@tracht-digital-labs/tds-shared/api";
import { invalidate, useCachedJson } from "@tracht-digital-labs/tds-shared/data";
import { FileDropZone } from "@tracht-digital-labs/tds-shared/dropzone";
import { IMAGE_ACCEPT, imageUrl, shrinkImage, type BlogImage } from "./blogMedia";

export interface MediaPick {
  label: string;
  /** The image goes into the text, where it needs a description. */
  needsAlt?: boolean;
  onPick: (image: BlogImage) => void;
}

const mediaPath = (blogKey: string) => `/blogs/${blogKey}/media`;

/** The images of a blog: upload, describe, delete, and with `pick` choose one for the article. */
export default function MediaLibrary({
  blogKey,
  pick,
  upload: uploads = true,
}: {
  blogKey: string;
  pick?: MediaPick;
  /** Off where the page already has a drop zone of its own. */
  upload?: boolean;
}) {
  const path = mediaPath(blogKey);
  const query = useCachedJson<{ media: BlogImage[] }>(path);
  const images = query.data?.media ?? [];
  const [uploading, setUploading] = useState(0);
  const [problems, setProblems] = useState<string[]>([]);
  const [removing, setRemoving] = useState<BlogImage | null>(null);
  const [busy, setBusy] = useState(false);

  const upload = async (files: File[]) => {
    setProblems([]);
    setUploading(files.length);
    let done = 0;
    for (const file of files) {
      const { problem } = await uploadImage(blogKey, file);
      if (problem === undefined) done += 1;
      else setProblems((all) => [...all, problem]);
      setUploading((left) => left - 1);
    }
    if (done > 0) toast.success(done === 1 ? "Bild hochgeladen." : `${done} Bilder hochgeladen.`);
  };

  const remove = async () => {
    if (!removing) return;
    setBusy(true);
    const res = await apiFetch(`${path}/${removing.key}`, { method: "DELETE" }).catch(() => null);
    setBusy(false);
    setRemoving(null);
    if (!res?.ok) {
      toast.danger(await describeFailureFrom(res, "Löschen fehlgeschlagen"));
      return;
    }
    toast.success("Bild gelöscht.");
    invalidate(path);
  };

  return (
    <div className="tds-stack">
      {uploads ? (
        <FileDropZone
          label="Bilder auswählen"
          hint="oder hierher ziehen · JPEG, PNG oder WebP"
          activeLabel="Loslassen zum Hochladen"
          accept={IMAGE_ACCEPT}
          multiple
          disabled={uploading > 0}
          onFiles={(files) => void upload(files)}
        >
          {uploading > 0 ? <Spinner size="sm" /> : null}
        </FileDropZone>
      ) : null}
      {problems.map((problem) => (
        <Alert key={problem}>{problem}</Alert>
      ))}
      {query.error ? <Alert>Bilder konnten nicht geladen werden ({query.error.message}).</Alert> : null}
      {query.loading ? <p><Spinner /></p> : null}
      {!query.loading && !query.error && images.length === 0 ? <p className="tds-empty">Noch keine Bilder.</p> : null}
      {images.length > 0 ? (
        <ul className="tds-list">
          {images.map((image) => (
            <ImageRow key={image.key} blogKey={blogKey} image={image} pick={pick} onRemove={() => setRemoving(image)} />
          ))}
        </ul>
      ) : null}
      <ConfirmDialog
        open={removing !== null}
        title={`Bild „${removing?.filename ?? ""}“ löschen?`}
        message="Das lässt sich nicht rückgängig machen."
        busy={busy}
        onConfirm={() => void remove()}
        onCancel={() => setRemoving(null)}
      />
    </div>
  );
}

/** Upload one image; returns it, or what went wrong. */
export async function uploadImage(
  blogKey: string,
  file: File,
): Promise<{ image: BlogImage; problem?: undefined } | { image?: undefined; problem: string }> {
  const path = mediaPath(blogKey);
  const form = new FormData();
  try {
    form.append("file", await shrinkImage(file));
  } catch {
    return { problem: `${file.name}: Die Datei lässt sich nicht als Bild lesen.` };
  }
  const res = await apiFetch(path, { method: "POST", body: form }).catch(() => null);
  if (!res?.ok) return { problem: `${file.name}: ${await describeFailureFrom(res, "Hochladen fehlgeschlagen")}` };
  const { media } = (await res.json()) as { media: BlogImage };
  invalidate(path);
  return { image: media };
}

/**
 * The mark "made with AI". It belongs to the image, so every article that shows
 * it gets the label; their cached pages are rebuilt.
 */
export function AiMark({ blogKey, image }: { blogKey: string; image: BlogImage }) {
  const [busy, setBusy] = useState(false);

  const save = async (aiGenerated: boolean) => {
    setBusy(true);
    const res = await sendJson(`${mediaPath(blogKey)}/${image.key}`, "PUT", { aiGenerated }).catch(() => null);
    setBusy(false);
    if (!res?.ok) {
      toast.danger(describeFailure(res, "KI-Markierung nicht gespeichert"));
      return;
    }
    toast.success(aiGenerated ? "Als KI-Bild markiert." : "KI-Markierung entfernt.");
    invalidate(mediaPath(blogKey));
    for (const slug of image.usedIn) {
      await sendJson(`/blogs/${blogKey}/cache/rebuild`, "POST", { slug }).catch(() => null);
    }
  };

  return (
    <label className="tds-row">
      <input
        type="checkbox"
        aria-label={`${image.filename}: KI-Bild`}
        checked={image.aiGenerated}
        disabled={busy}
        onChange={(e) => void save(e.target.checked)}
      />
      <span>KI-Bild (wird im Blog auf dem Bild gekennzeichnet)</span>
    </label>
  );
}

function ImageRow({
  blogKey,
  image,
  pick,
  onRemove,
}: {
  blogKey: string;
  image: BlogImage;
  pick?: MediaPick;
  onRemove: () => void;
}) {
  const path = mediaPath(blogKey);
  const [alt, setAlt] = useState(image.alt);
  const described = alt.trim() !== "";

  const saveAlt = async () => {
    if (alt.trim() === image.alt) return;
    const res = await sendJson(`${path}/${image.key}`, "PUT", { alt: alt.trim() }).catch(() => null);
    if (!res?.ok) {
      toast.danger(describeFailure(res, "Bildbeschreibung nicht gespeichert"));
      return;
    }
    toast.success("Bildbeschreibung gespeichert.");
    invalidate(path);
  };

  return (
    <li className="tds-list__row">
      <div className="flex flex-wrap items-start gap-3">
        <img src={imageUrl(image)} alt="" width={96} height={72} loading="lazy" className="w-24 h-18 object-cover" />
        <div className="tds-stack tds-stack--tight grow">
          <label className="tds-field-row">
            <span>Bildbeschreibung</span>
            <input
              className="field-boxed"
              value={alt}
              maxLength={300}
              placeholder="Was ist zu sehen?"
              onChange={(e) => setAlt(e.target.value)}
              onBlur={() => void saveAlt()}
            />
          </label>
          <AiMark blogKey={blogKey} image={image} />
          <span className="marginalia break-all">
            {image.filename} · {image.width} × {image.height} ·{" "}
            {image.usedIn.length > 0 ? `verwendet in ${image.usedIn.join(", ")}` : "nicht verwendet"}
          </span>
          {pick?.needsAlt && !described ? (
            <span className="marginalia">Zum Einfügen zuerst beschreiben, was zu sehen ist.</span>
          ) : null}
        </div>
      </div>
      <div className="tds-toolbar">
        {pick ? (
          <button
            type="button"
            className="btn btn-primary"
            aria-label={`${image.filename}: ${pick.label}`}
            disabled={pick.needsAlt && !described}
            onClick={() => pick.onPick({ ...image, alt: alt.trim() })}
          >
            {pick.label}
          </button>
        ) : (
          <button
            type="button"
            className="btn btn-ghost"
            aria-label={`${image.filename} löschen`}
            disabled={image.usedIn.length > 0}
            title={image.usedIn.length > 0 ? "Wird in einem Beitrag verwendet" : undefined}
            onClick={onRemove}
          >
            Löschen
          </button>
        )}
      </div>
    </li>
  );
}
