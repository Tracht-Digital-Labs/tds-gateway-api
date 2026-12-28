import { describeFailure, sendJson } from "@tracht-digital-labs/tds-shared/api";

/** What a failed send action means for the person at the panel. */
export async function sendFailure(res: Response | null, action: string): Promise<string> {
  const body = (await res?.clone().json().catch(() => null)) as { code?: string } | null | undefined;
  if (body?.code === "mailer") return "Es ist kein E-Mail-Versand eingerichtet (Einstellungen → E-Mail (SMTP)).";
  if (body?.code === "origin") return "Der Blog ist nicht verbunden (Einstellungen → Blog). Ohne seine Adresse gibt es keine Links für die E-Mail.";
  return describeFailure(res, action);
}

export interface BatchResult {
  sent: number;
  failed: number;
  remaining: number;
}

/**
 * Ask for batches until nobody is left, reporting after each. Returns null
 * when the issue is finished, otherwise why it stopped; the rest stays queued.
 *
 * A batch in which every mail fails stops the run: the mail server is the
 * problem then, and going on would only mark the whole list as failed.
 */
export async function sendAll(issuePath: string, onBatch: (result: BatchResult) => void): Promise<string | null> {
  for (;;) {
    const res = await sendJson(`${issuePath}/batch`, "POST").catch(() => null);
    if (!res?.ok) return sendFailure(res, "Versand unterbrochen");
    const result = (await res.json()) as BatchResult;
    onBatch(result);
    if (result.sent === 0 && result.failed > 0) return "Der Mailserver hat alle E-Mails abgelehnt. Bitte prüfen Sie Einstellungen → E-Mail (SMTP).";
    if (result.remaining === 0) return null;
    if (result.sent === 0) return "Eine andere Sitzung verschickt gerade die letzten E-Mails. Bitte sehen Sie in einigen Minuten noch einmal nach.";
  }
}
