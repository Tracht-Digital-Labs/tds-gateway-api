import { useState } from "react";
import { Alert, ConfirmDialog, Spinner, StatusChip, toast } from "@tracht-digital-labs/tds-shared/components";
import { apiFetch, describeFailure, sendJson } from "@tracht-digital-labs/tds-shared/api";
import { invalidate, staleClass, useCachedJson } from "@tracht-digital-labs/tds-shared/data";
import { formatDateTime } from "@tracht-digital-labs/tds-shared/format";
import NewsletterEditor, { type IssueDraft } from "./NewsletterEditor";
import { sendAll, sendFailure } from "./newsletterSend";

interface Issue extends IssueDraft {
  id: number;
  status: string;
  created_at: string;
  sent_at: string | null;
  deliveries: { queued: number; sending: number; sent: number; failed: number; unclear: number };
}

const STATUS = {
  draft: { label: "Entwurf", tone: "warning" },
  sending: { label: "Versand offen", tone: "info" },
  sent: { label: "Versendet", tone: "success" },
} as const;

const NEW_ISSUE: IssueDraft = { id: null, lang: "de", subject: "", intro: "", post_slugs: [] };

/** Issues: write, test, send, and pick up a send that was interrupted. */
export default function NewsletterIssues({ blogKey }: { blogKey: string }) {
  const base = `/blogs/${blogKey}/newsletter/issues`;
  const query = useCachedJson<{ issues: Issue[] }>(base);
  const subscribers = useCachedJson<{ counts: Record<string, number> }>(`/blogs/${blogKey}/newsletter/subscribers`);
  const issues = query.data?.issues ?? [];
  const [editing, setEditing] = useState<IssueDraft | null>(null);
  const [confirm, setConfirm] = useState<{ action: "send" | "delete"; issue: Issue } | null>(null);
  const [busy, setBusy] = useState(false);
  const [progress, setProgress] = useState<string | null>(null);
  const [problem, setProblem] = useState<string | null>(null);

  const deliver = async (issue: Issue) => {
    let sent = 0;
    setProgress(`„${issue.subject}“ wird verschickt …`);
    const stopped = await sendAll(`${base}/${issue.id}`, (batch) => {
      sent += batch.sent;
      setProgress(`„${issue.subject}“ wird verschickt: ${sent} verschickt, ${batch.remaining} offen.`);
    });
    setProgress(null);
    setProblem(stopped);
    if (stopped === null) toast.success(`Versand abgeschlossen: ${sent} E-Mails verschickt.`);
  };

  /** Run one action at a time, starting with `route` when the issue needs it first. */
  const send = async (issue: Issue, route: "start" | "retry" | null) => {
    setBusy(true);
    setProblem(null);
    setConfirm(null);
    const res = route === null ? null : await sendJson(`${base}/${issue.id}/${route}`, "POST").catch(() => null);
    if (route === null || res?.ok) {
      await deliver(issue);
    } else if (route === "start" && res?.status === 422) {
      setProblem("In dieser Sprache gibt es noch keine bestätigten Abonnenten.");
    } else if (route === "start" && res?.status === 409) {
      setProblem("Der Versand hat schon begonnen, oder ein ausgewählter Beitrag ist nicht mehr veröffentlicht.");
    } else {
      setProblem(await sendFailure(res, "Versand konnte nicht beginnen"));
    }
    setBusy(false);
    invalidate(base);
  };

  const remove = async (issue: Issue) => {
    setBusy(true);
    const res = await apiFetch(`${base}/${issue.id}`, { method: "DELETE" }).catch(() => null);
    setBusy(false);
    setConfirm(null);
    if (res?.ok) toast.success("Entwurf gelöscht.");
    else toast.danger(describeFailure(res, "Löschen fehlgeschlagen"));
    invalidate(base);
  };

  if (editing) {
    return (
      <NewsletterEditor
        blogKey={blogKey}
        draft={editing}
        onClose={() => {
          setEditing(null);
          invalidate(base);
        }}
      />
    );
  }

  const recipients = confirm ? subscribers.data?.counts[`confirmed_${confirm.issue.lang}`] : undefined;
  return (
    <div className="tds-stack">
      <div className="tds-toolbar">
        <button className="btn btn-primary" type="button" disabled={busy} onClick={() => setEditing(NEW_ISSUE)}>Neue Ausgabe</button>
      </div>
      <div role="status">
        {progress ? <Alert tone="neutral">{progress} Bitte lassen Sie diese Seite geöffnet.</Alert> : null}
      </div>
      {problem ? <Alert>{problem}</Alert> : null}
      {query.error ? <Alert>Ausgaben konnten nicht geladen werden ({query.error.message}).</Alert> : null}
      {query.loading ? <p><Spinner /></p> : null}
      {query.data && issues.length === 0 ? <p className="tds-empty">Noch keine Ausgaben.</p> : null}
      {issues.length > 0 ? (
        <ul className={staleClass(query.stale, "tds-list")} aria-busy={query.stale}>
          {issues.map((issue) => (
            <li key={issue.id} className="tds-list__row">
              <strong>{issue.subject}</strong>
              <span className="chip chip--neutral">{issue.lang}</span>
              <StatusChip status={issue.status} map={STATUS} />
              <span className="marginalia">{summary(issue)}</span>
              <span className="tds-row ml-auto">
                {issue.status === "draft" ? (
                  <>
                    <button className="btn btn-ghost" type="button" disabled={busy} onClick={() => setEditing(issue)}>Bearbeiten</button>
                    <button className="btn btn-ghost" type="button" disabled={busy} onClick={() => setConfirm({ action: "delete", issue })}>Löschen</button>
                    <button className="btn btn-primary" type="button" disabled={busy} onClick={() => setConfirm({ action: "send", issue })}>Versenden</button>
                  </>
                ) : null}
                {issue.status === "sending" ? (
                  <button className="btn btn-primary" type="button" disabled={busy} onClick={() => void send(issue, null)}>Versand fortsetzen</button>
                ) : null}
                {issue.deliveries.failed > 0 ? (
                  <button className="btn btn-ghost" type="button" disabled={busy} onClick={() => void send(issue, "retry")}>Fehlgeschlagene erneut senden</button>
                ) : null}
              </span>
            </li>
          ))}
        </ul>
      ) : null}

      <ConfirmDialog
        open={confirm !== null}
        title={confirm?.action === "send" ? "Ausgabe jetzt versenden?" : "Entwurf löschen?"}
        message={
          confirm?.action === "send"
            ? `„${confirm.issue.subject}“ geht an ${recipients === undefined ? "alle" : recipients} bestätigte Abonnenten (${confirm.issue.lang}). Das lässt sich nicht zurücknehmen.`
            : confirm?.issue.subject
        }
        confirmLabel={confirm?.action === "send" ? "Versenden" : "Löschen"}
        destructive={confirm?.action !== "send"}
        busy={busy}
        onConfirm={() => {
          if (confirm) void (confirm.action === "send" ? send(confirm.issue, "start") : remove(confirm.issue));
        }}
        onCancel={() => setConfirm(null)}
      />
    </div>
  );
}

function summary(issue: Issue): string {
  if (issue.status === "draft") return `angelegt ${formatDateTime(issue.created_at)}`;
  const { queued, sending, sent, failed, unclear } = issue.deliveries;
  return [
    `${sent} verschickt`,
    queued + sending > 0 ? `${queued + sending} offen` : "",
    failed > 0 ? `${failed} fehlgeschlagen` : "",
    // The request broke off mid-mail; sending again could deliver it twice.
    unclear > 0 ? `${unclear} unklar` : "",
    issue.sent_at ? formatDateTime(issue.sent_at) : "",
  ].filter(Boolean).join(", ");
}
