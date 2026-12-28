import { useState, type ReactNode } from "react";
import { Alert, Spinner, toast } from "@tracht-digital-labs/tds-shared/components";
import { AnimatedItem, AnimatedList } from "@tracht-digital-labs/tds-shared/motion/react";
import { resolveChipVariant } from "@tracht-digital-labs/tds-shared/design";
import { apiFetch, describeFailure, sendJson } from "@tracht-digital-labs/tds-shared/api";
import { downloadBlob } from "@tracht-digital-labs/tds-shared/download";
import { FileDropZone } from "@tracht-digital-labs/tds-shared/dropzone";
import { formatBytes } from "@tracht-digital-labs/tds-shared/format";
import Timestamp from "./Timestamp";
import {
  PRIORITY_LABELS,
  SOURCE_LABELS,
  TICKET_PATHS,
  TYPE_LABELS,
  senderName,
  type Attachment,
  type Comment,
  type TicketDetail,
  type Viewer,
} from "./ticket";

/** One ticket: facts, description, attachments, thread and reply box. */
export default function TicketDetailView({
  ticket,
  viewer,
  statusControl,
  backHref,
  onBack,
  onReload,
}: {
  ticket: TicketDetail;
  viewer: Viewer;
  /** The admin board's status form; the portal cannot change a status. */
  statusControl?: ReactNode;
  /** Set when the ticket was opened from the board: "back" is then a link to it. */
  backHref?: string;
  onBack: () => void;
  onReload: () => void;
}) {
  const path = `${TICKET_PATHS[viewer]}/${ticket.id}`;

  const upload = async (file: File) => {
    const form = new FormData();
    form.append("file", file);
    const res = await apiFetch(`${path}/attachments`, { method: "POST", body: form }).catch(() => null);
    if (res === null || !res.ok) {
      toast.danger(describeFailure(res, "Upload fehlgeschlagen"));
      return;
    }
    toast.success(`„${file.name}“ hochgeladen.`);
    onReload();
  };

  return (
    <article className="tds-stack tds-stack--loose">
      <div>
        {backHref ? (
          <a className="btn btn-ghost" href={backHref}>
            ← Zum Board
          </a>
        ) : (
          <button type="button" className="btn btn-ghost" onClick={onBack}>
            ← Zurück
          </button>
        )}
      </div>

      <header className="tds-row tds-row--between">
        <h2 className="text-xl font-semibold">{ticket.subject}</h2>
        <span className={`chip ${resolveChipVariant(ticket.status_color)}`}>{ticket.status_name}</span>
      </header>

      {ticket.customer_action_required ? <ActionNote note={ticket.customer_action_note} viewer={viewer} /> : null}

      <Facts ticket={ticket} viewer={viewer} />
      {statusControl}

      <section className="tds-stack tds-stack--tight">
        <h3 className="font-semibold">Beschreibung</h3>
        <p className="whitespace-pre-wrap break-words">{ticket.description}</p>
      </section>

      {ticket.attachments.length > 0 ? <Attachments path={path} attachments={ticket.attachments} /> : null}

      <section className="tds-stack">
        <h3 className="font-semibold">Verlauf</h3>
        {ticket.comments.length === 0 ? <p className="tds-empty">Noch keine Antworten.</p> : null}
        <Thread comments={ticket.comments} viewer={viewer} customer={senderName(ticket) ?? "Kunde"} />
      </section>

      <ReplyBox path={path} viewer={viewer} onSent={onReload} />
      <FileDropZone
        label="Datei anhängen"
        hint="oder hierher ziehen"
        activeLabel="Loslassen zum Anhängen"
        onFiles={([file]) => {
          if (file) void upload(file);
        }}
      />
    </article>
  );
}

function ActionNote({ note, viewer }: { note: string | null; viewer: Viewer }) {
  if (viewer === "owner") {
    return <Alert tone="warning">Wartet auf den Kunden{note ? `: ${note}` : "."}</Alert>;
  }
  return (
    <Alert tone="warning">
      <strong>Aktion erforderlich:</strong> <span>{note ?? "Bitte antworten Sie."}</span>
    </Alert>
  );
}

function Facts({ ticket, viewer }: { ticket: TicketDetail; viewer: Viewer }) {
  return (
    <dl className="tds-card grid gap-x-6 gap-y-3 p-4 sm:grid-cols-2 lg:grid-cols-3">
      <Fact label="Ticket">#{ticket.id}</Fact>
      <Fact label="Typ">{ticket.type ? (TYPE_LABELS[ticket.type] ?? ticket.type) : null}</Fact>
      <Fact label="Priorität">{PRIORITY_LABELS[ticket.priority] ?? ticket.priority}</Fact>
      {viewer === "owner" ? (
        <>
          <Fact label="Name">{ticket.from_name}</Fact>
          <Fact label="Firma">{ticket.from_company}</Fact>
          <Fact label="E-Mail">
            {ticket.from_email ? <a className="underline" href={`mailto:${ticket.from_email}`}>{ticket.from_email}</a> : null}
          </Fact>
          <Fact label="Eingang über">
            {ticket.source ? (SOURCE_LABELS[ticket.source] ?? ticket.source) : null}
          </Fact>
        </>
      ) : null}
      <Fact label="Erstellt">{ticket.created_at ? <Timestamp value={ticket.created_at} /> : null}</Fact>
      <Fact label="Aktualisiert">{ticket.updated_at ? <Timestamp value={ticket.updated_at} /> : null}</Fact>
    </dl>
  );
}

/** A labelled value; a value the ticket does not carry takes no space. */
function Fact({ label, children }: { label: string; children: ReactNode }) {
  if (!children) return null;
  return (
    <div className="min-w-0">
      <dt className="marginalia">{label}</dt>
      <dd className="m-0 break-words">{children}</dd>
    </div>
  );
}

/**
 * Downloads go through `apiFetch`, not a plain link: a link cannot send the
 * active company, so a member of several companies got a 404 for the file.
 */
function Attachments({ path, attachments }: { path: string; attachments: Attachment[] }) {
  const download = async (attachment: Attachment) => {
    const res = await apiFetch(`${path}/attachments/${attachment.id}`).catch(() => null);
    if (res === null || !res.ok) {
      toast.danger(describeFailure(res, "Anhang konnte nicht geladen werden"));
      return;
    }
    downloadBlob(await res.blob(), attachment.filename);
  };

  return (
    <section className="tds-stack tds-stack--tight">
      <h3 className="font-semibold">Anhänge</h3>
      <AnimatedList className="tds-list">
        {attachments.map((a) => (
          <AnimatedItem key={a.id} className="tds-list__row">
            <div>
              <strong>{a.filename}</strong>
              <span className="marginalia flex flex-wrap gap-x-5 gap-y-1">
                <span>{formatBytes(a.size_bytes)}</span>
                <Timestamp value={a.created_at} />
              </span>
            </div>
            <button
              type="button"
              className="btn btn-ghost"
              aria-label={`${a.filename} herunterladen`}
              onClick={() => void download(a)}
            >
              Herunterladen
            </button>
          </AnimatedItem>
        ))}
      </AnimatedList>
    </section>
  );
}

/**
 * The conversation. The reader's own side is right-aligned (`--own`), so the
 * same comment sits on opposite sides in the portal and in the admin panel.
 */
function Thread({ comments, viewer, customer }: { comments: Comment[]; viewer: Viewer; customer: string }) {
  const customerLabel = viewer === "customer" ? "Sie" : customer;
  return (
    <AnimatedList as="ol" className="tds-thread">
      {comments.map((c) => (
        <AnimatedItem
          key={c.id}
          className={`tds-thread__item ${c.author_type === viewer ? "tds-thread__item--own" : "tds-thread__item--other"}`}
        >
          <header className="tds-row marginalia">
            <span className="tds-thread__author">{c.author_type === "owner" ? "Support" : customerLabel}</span>
            <Timestamp value={c.created_at} />
            {c.is_internal ? <span className="chip chip--warning">Intern</span> : null}
          </header>
          <p className="whitespace-pre-wrap">{c.body}</p>
        </AnimatedItem>
      ))}
    </AnimatedList>
  );
}

function ReplyBox({ path, viewer, onSent }: { path: string; viewer: Viewer; onSent: () => void }) {
  const [reply, setReply] = useState("");
  const [internal, setInternal] = useState(false);
  const [sending, setSending] = useState(false);

  // The draft is only cleared once the POST succeeded, so a rejected reply
  // never costs the text.
  const send = async () => {
    const body = reply.trim();
    if (body === "") return;
    setSending(true);
    const payload = viewer === "owner" ? { body, is_internal: internal } : { body };
    const res = await sendJson(`${path}/comments`, "POST", payload).catch(() => null);
    setSending(false);
    if (res === null || !res.ok) {
      toast.danger(
        describeFailure(res, internal ? "Notiz konnte nicht gespeichert werden" : "Antwort konnte nicht gesendet werden"),
      );
      return;
    }
    setReply("");
    onSent();
  };

  return (
    <div className="tds-compose">
      <textarea
        className="field-boxed"
        value={reply}
        onChange={(e) => setReply(e.target.value)}
        placeholder={internal ? "Interne Notiz schreiben …" : "Antwort schreiben …"}
        aria-label={internal ? "Interne Notiz" : "Antwort"}
        rows={4}
      />
      {viewer === "owner" ? (
        <label className="tds-row">
          <input type="checkbox" checked={internal} onChange={(e) => setInternal(e.target.checked)} />
          Interne Notiz, für den Kunden nicht sichtbar
        </label>
      ) : null}
      <div className="tds-compose__actions">
        <button
          type="button"
          className="btn btn-primary"
          onClick={send}
          disabled={sending || reply.trim() === ""}
          aria-busy={sending}
        >
          {sending ? <Spinner size="sm" /> : null}
          {internal ? "Notiz speichern" : "Senden"}
        </button>
      </div>
    </div>
  );
}
