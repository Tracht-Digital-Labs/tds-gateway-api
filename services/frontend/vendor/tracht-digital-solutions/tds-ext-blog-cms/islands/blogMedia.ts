import { apiUrl } from "@tracht-digital-labs/tds-shared/api";

export interface BlogImage {
  key: string;
  filename: string;
  alt: string;
  /** Made with AI: the blog says so on the picture. */
  aiGenerated: boolean;
  width: number;
  height: number;
  sizeBytes: number;
  /** Slugs of the articles that show it. */
  usedIn: string[];
}

export const IMAGE_ACCEPT = "image/jpeg,image/png,image/webp";

/** Wider than any column of the blog on a high-resolution screen. */
const MAX_EDGE = 1920;

/**
 * The image's public address. Absolute, because an article is read on other
 * hosts than the API. The size travels along so a page can reserve the space
 * before the image arrives.
 */
export const imageUrl = (image: Pick<BlogImage, "key" | "width" | "height">): string =>
  apiUrl(`/content/blog-media/${image.key}?size=${image.width}x${image.height}`);

/** The library key inside an image's public address. */
export const imageKey = (url: string): string | null => /\/content\/blog-media\/([a-f0-9]{24})/.exec(url)?.[1] ?? null;

export const imageMarkdown = (image: BlogImage): string => `![${image.alt}](${imageUrl(image)})`;

/** Put a block on lines of its own at the cursor; returns the text and the cursor behind it. */
export function insertBlock(text: string, block: string, at: number): { text: string; cursor: number } {
  const before = text.slice(0, at).replace(/\n*$/, "");
  const after = text.slice(at).replace(/^\n*/, "");
  const head = before === "" ? block : `${before}\n\n${block}`;
  return { text: `${head}\n\n${after}`, cursor: head.length + 2 };
}

/** The size that fits the longest edge into the limit; never larger than the original. */
export function fitSize(width: number, height: number, max = MAX_EDGE): { width: number; height: number } {
  const scale = Math.min(1, max / Math.max(width, height));
  return { width: Math.max(1, Math.round(width * scale)), height: Math.max(1, Math.round(height * scale)) };
}

/**
 * Scale a photo down and re-encode it as WebP before the upload. That also
 * drops its metadata, which for a phone photo includes where it was taken.
 * Rejects when the browser cannot read the file as an image.
 */
export async function shrinkImage(file: File): Promise<File> {
  const bitmap = await createImageBitmap(file, { imageOrientation: "from-image" });
  const { width, height } = fitSize(bitmap.width, bitmap.height);
  const canvas = document.createElement("canvas");
  canvas.width = width;
  canvas.height = height;
  canvas.getContext("2d")!.drawImage(bitmap, 0, 0, width, height);
  bitmap.close();
  const encode = (type: string) => new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, type, 0.85));
  let blob = await encode("image/webp");
  // A browser without a WebP encoder answers with PNG, which is far too large
  // for a photo. A PNG stays one, because JPEG would lose its transparency.
  if (blob !== null && blob.type !== "image/webp" && file.type !== "image/png") blob = await encode("image/jpeg");
  if (blob === null) throw new Error("encode failed");
  const extension = { "image/webp": "webp", "image/jpeg": "jpg" }[blob.type] ?? "png";
  return new File([blob], `${file.name.replace(/\.[^.]*$/, "")}.${extension}`, { type: blob.type });
}
