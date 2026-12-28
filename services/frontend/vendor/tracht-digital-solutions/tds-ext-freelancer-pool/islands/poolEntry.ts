/** One pool entry as `GET /freelancer-pool/entries` returns it. */
export interface PoolEntry {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  location: string | null;
  work_mode: WorkMode | null;
  skills: string;
  message: string | null;
  links: string[];
  lang: "de" | "en";
  status: Status;
  note: string | null;
  consent_at: string;
  consent_version: string;
  created_at: string;
}

export type Status = "new" | "contacted" | "archived";
export type WorkMode = "remote" | "onsite" | "both";

export const STATUS_LABELS: Record<Status, string> = {
  new: "Neu",
  contacted: "Kontaktiert",
  archived: "Archiviert",
};

export const WORK_MODE_LABELS: Record<WorkMode, string> = {
  remote: "Remote",
  onsite: "Vor Ort",
  both: "Remote und vor Ort",
};

/** The API stores UTC without a zone; shown as a German date. */
export function formatDate(utc: string): string {
  const date = new Date(`${utc.replace(" ", "T")}Z`);
  return Number.isNaN(date.getTime())
    ? utc
    : date.toLocaleDateString("de-DE", { day: "2-digit", month: "2-digit", year: "numeric" });
}

/** "linkedin.com/in/erika": host without www plus path, so the row says where a link goes. */
export function linkLabel(url: string): string {
  try {
    const u = new URL(url);
    const path = u.pathname.replace(/\/+$/, "");
    return `${u.hostname.replace(/^www\./, "")}${path}`;
  } catch {
    return url;
  }
}
