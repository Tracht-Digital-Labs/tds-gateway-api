import { useEffect, useState, type FormEvent } from "react";
import { Alert, ConfirmDialog, FormAlert, Spinner, toast } from "@tracht-digital-labs/tds-shared/components";
import { apiFetch, describeFailure, describeFailureFrom, sendJson } from "@tracht-digital-labs/tds-shared/api";
import type { MaskedSetting } from "@tracht-digital-labs/tds-shared/admin";

interface Sender {
  id: number;
  kind: "person" | "company";
  address: string;
  name: string | null;
  company_id: number | null;
  company_name: string | null;
  company_email: string | null;
}

interface Company {
  id: number;
  name: string;
}

const NS = "/admin/settings/support-tickets";
const SENDERS = "/admin/tickets/senders";

/** What an email without a ticket becomes. Mirrors the API's `ImapConfig` modes. */
const RULES = [
  { value: "off", label: "Aus", hint: "Das Postfach wird nicht abgerufen." },
  {
    value: "reply",
    label: "Nur Antworten auf bestehende Tickets",
    hint: "Antworten landen am passenden Ticket. Andere E-Mails werden verworfen, auch die der unten eingetragenen Absender.",
  },
  {
    value: "allowlist",
    label: "Neue Tickets nur von berechtigten Absendern",
    hint: "Personen und Firmen aus der Liste unten dürfen per E-Mail ein Ticket erstellen.",
  },
  {
    value: "all",
    label: "Neue Tickets von allen Absendern",
    hint: "Jede E-Mail wird zu einem Ticket, auch Spam. Nur für ein Postfach geeignet, das ausschließlich Support-Mails empfängt.",
  },
] as const;

/** Who may open a ticket by email: the rule, and the people and companies it names. */
export default function SenderRights() {
  const [mode, setMode] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [allowlist, setAllowlist] = useState("");
  const [matchCompany, setMatchCompany] = useState(true);
  const [savedMode, setSavedMode] = useState("reply");
  const [busy, setBusy] = useState(false);

  const load = async () => {
    const res = await apiFetch(NS).catch(() => null);
    if (!res?.ok) {
      setError(describeFailure(res, "Regel konnte nicht geladen werden", { adminOnly: true }));
      return;
    }
    const { settings = [] } = (await res.json()) as { settings?: MaskedSetting[] };
    const stored = new Map(settings.map((s) => [s.key, s.value ?? ""]));
    const current = stored.get("ingest_mode") || "reply";
    setMode(current);
    setSavedMode(current);
    setAllowlist(stored.get("ingest_allowlist") ?? "");
    setMatchCompany(stored.get("ingest_match_company") !== "0");
    setError(null);
  };

  useEffect(() => {
    void load();
  }, []);

  const save = async (nextMode: string) => {
    setBusy(true);
    const res = await sendJson(NS, "PUT", {
      settings: [
        { key: "ingest_mode", secret: false, value: nextMode },
        { key: "ingest_allowlist", secret: false, value: allowlist.trim() },
        { key: "ingest_match_company", secret: false, value: matchCompany ? "1" : "0" },
      ],
    }).catch(() => null);
    setBusy(false);
    if (!res?.ok) {
      toast.danger(describeFailure(res, "Speichern fehlgeschlagen"));
      return;
    }
    setMode(nextMode);
    setSavedMode(nextMode);
    toast.success("Regel gespeichert.");
  };

  if (error) return <FormAlert message={error} />;
  if (mode === null) return <p><Spinner /></p>;

  return (
    <div className="tds-stack tds-stack--loose">
      <div className="tds-stack">
        <label className="block">
          <span className="text-sm">Regel</span>
          <select className="field-boxed" value={mode} onChange={(e) => setMode(e.target.value)}>
            {RULES.map((rule) => (
              <option key={rule.value} value={rule.value}>
                {rule.label}
              </option>
            ))}
          </select>
        </label>
        <p className="marginalia">{RULES.find((rule) => rule.value === mode)?.hint}</p>

        {mode === "allowlist" && allowlist !== "" ? (
          <label className="block">
            <span className="text-sm">Weitere Adressen und Domains</span>
            <textarea
              className="field-boxed"
              rows={3}
              value={allowlist}
              onChange={(e) => setAllowlist(e.target.value)}
            />
            <span className="marginalia">
              Aus der bisherigen Liste, eine je Zeile. Sie gelten weiter; neue Absender gehören in die Liste unten.
            </span>
          </label>
        ) : null}

        <label className="tds-toggle-row">
          <span>Absender anhand der Firmenadresse zuordnen</span>
          <input type="checkbox" checked={matchCompany} onChange={(e) => setMatchCompany(e.target.checked)} />
        </label>
        <p className="marginalia">
          Schreibt jemand von der Adresse, die im Firmenverzeichnis steht, sieht die Firma das Ticket in ihrem Portal.
        </p>
        <div className="tds-toolbar">
          <button type="button" className="btn btn-primary" onClick={() => void save(mode)} disabled={busy}>
            {busy ? <Spinner size="sm" /> : "Regel speichern"}
          </button>
        </div>
      </div>

      <Senders
        inactive={savedMode === "reply" || savedMode === "off"}
        activating={busy}
        onActivate={() => void save("allowlist")}
      />
    </div>
  );
}

function Senders({
  inactive,
  activating,
  onActivate,
}: {
  /** The stored rule ignores this list. */
  inactive: boolean;
  activating: boolean;
  onActivate: () => void;
}) {
  const [senders, setSenders] = useState<Sender[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [removing, setRemoving] = useState<Sender | null>(null);
  const [busy, setBusy] = useState(false);

  const load = async () => {
    const res = await apiFetch(SENDERS).catch(() => null);
    if (!res?.ok) {
      setError(describeFailure(res, "Absender konnten nicht geladen werden", { adminOnly: true }));
      return;
    }
    setSenders(((await res.json()) as { senders: Sender[] }).senders);
    setError(null);
  };

  useEffect(() => {
    void load();
  }, []);

  const remove = async () => {
    if (!removing) return;
    setBusy(true);
    const res = await apiFetch(`${SENDERS}/${removing.id}`, { method: "DELETE" }).catch(() => null);
    setBusy(false);
    setRemoving(null);
    if (!res?.ok) {
      toast.danger(describeFailure(res, "Entziehen fehlgeschlagen"));
      return;
    }
    toast.success("Recht entzogen.");
    await load();
  };

  return (
    <section className="tds-stack">
      <h3>Berechtigte Personen und Firmen</h3>
      <FormAlert message={error} />
      {inactive && senders && senders.length > 0 ? (
        <Alert tone="warning">
          <div className="tds-row tds-row--between">
            <span>Die Liste wirkt noch nicht: Die gespeicherte Regel lässt keine neuen Tickets per E-Mail zu.</span>
            <button type="button" className="btn btn-ghost" onClick={onActivate} disabled={activating}>
              Berechtigte zulassen
            </button>
          </div>
        </Alert>
      ) : null}
      {senders === null && !error ? <p><Spinner /></p> : null}
      {senders?.length === 0 ? <p className="tds-empty">Noch niemand eingetragen.</p> : null}
      {senders && senders.length > 0 ? (
        <ul className="tds-list">
          {senders.map((sender) => (
            <li key={sender.id} className="tds-list__row">
              <div className="tds-stack tds-stack--tight">
                <span className="tds-row">
                  <strong>{senderTitle(sender)}</strong>
                  <span className="chip chip--neutral">{sender.kind === "company" ? "Firma" : "Person"}</span>
                </span>
                <span className="marginalia">{senderFacts(sender)}</span>
              </div>
              <button
                type="button"
                className="btn btn-ghost"
                aria-label={`${senderTitle(sender)}: Recht entziehen`}
                onClick={() => setRemoving(sender)}
              >
                Entziehen
              </button>
            </li>
          ))}
        </ul>
      ) : null}
      <AddSender onAdded={load} />
      <ConfirmDialog
        open={removing !== null}
        title={removing ? `${senderTitle(removing)}: Recht entziehen?` : ""}
        message="Neue E-Mails dieses Absenders erstellen dann kein Ticket mehr. Bestehende Tickets bleiben."
        confirmLabel="Entziehen"
        busy={busy}
        onConfirm={() => void remove()}
        onCancel={() => setRemoving(null)}
      />
    </section>
  );
}

const companyLabel = (sender: Sender) => sender.company_name ?? `Firma ${sender.company_id}`;

const senderTitle = (sender: Sender) =>
  sender.kind === "company" ? companyLabel(sender) : (sender.name ?? sender.address);

/** What the sender is recognised by, and where the tickets go. */
function senderFacts(sender: Sender): string {
  if (sender.kind === "person") {
    return [sender.name ? sender.address : null, sender.company_id ? `Tickets für ${companyLabel(sender)}` : "ohne Firma"]
      .filter(Boolean)
      .join(" · ");
  }
  const known = [sender.company_email, sender.address ? `alle Adressen @${sender.address}` : null].filter(Boolean);
  return known.length > 0 ? known.join(" · ") : "Keine Adresse im Firmenverzeichnis: Diese Firma wird noch nicht erkannt.";
}

function AddSender({ onAdded }: { onAdded: () => Promise<void> }) {
  const [kind, setKind] = useState<Sender["kind"]>("person");
  const [address, setAddress] = useState("");
  const [name, setName] = useState("");
  const [companyId, setCompanyId] = useState("");
  /** null: the company directory is not installed or did not answer. */
  const [companies, setCompanies] = useState<Company[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    apiFetch("/admin/companies")
      .then(async (res) => (res.ok ? ((await res.json()) as { companies?: Company[] }).companies ?? null : null))
      .then(setCompanies)
      .catch(() => setCompanies(null));
  }, []);

  const add = async (event: FormEvent) => {
    event.preventDefault();
    setBusy(true);
    const res = await sendJson(SENDERS, "POST", {
      kind,
      address: address.trim(),
      name: kind === "person" ? name.trim() : "",
      company_id: companyId === "" ? null : Number(companyId),
    }).catch(() => null);
    setBusy(false);
    if (!res?.ok) {
      // The refusal names the field to correct, so it stays at the form.
      setError(await describeFailureFrom(res, "Eintragen fehlgeschlagen"));
      return;
    }
    setError(null);
    setAddress("");
    setName("");
    setCompanyId("");
    toast.success("Absender eingetragen.");
    await onAdded();
  };

  return (
    <form className="tds-card tds-stack" onSubmit={(event) => void add(event)}>
      <h4>Absender eintragen</h4>
      <FormAlert message={error} />
      <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <label className="block">
          <span className="text-sm">Art</span>
          <select className="field-boxed" value={kind} onChange={(e) => setKind(e.target.value as Sender["kind"])}>
            <option value="person">Person</option>
            <option value="company" disabled={companies === null}>
              Firma
            </option>
          </select>
        </label>
        {companies !== null ? (
          <label className="block">
            <span className="text-sm">{kind === "company" ? "Firma" : "Firma (optional)"}</span>
            <select
              className="field-boxed"
              value={companyId}
              required={kind === "company"}
              onChange={(e) => setCompanyId(e.target.value)}
            >
              <option value="">{kind === "company" ? "Bitte wählen" : "Keine"}</option>
              {companies.map((company) => (
                <option key={company.id} value={company.id}>
                  {company.name}
                </option>
              ))}
            </select>
          </label>
        ) : null}
        <label className="block">
          <span className="text-sm">{kind === "company" ? "Domain (optional)" : "E-Mail-Adresse"}</span>
          <input
            className="field-boxed"
            type={kind === "company" ? "text" : "email"}
            value={address}
            required={kind === "person"}
            placeholder={kind === "company" ? "firma.de" : "name@firma.de"}
            autoComplete="off"
            onChange={(e) => setAddress(e.target.value)}
          />
        </label>
        {kind === "person" ? (
          <label className="block">
            <span className="text-sm">Name (optional)</span>
            <input
              className="field-boxed"
              type="text"
              value={name}
              autoComplete="off"
              onChange={(e) => setName(e.target.value)}
            />
          </label>
        ) : null}
      </div>
      <p className="marginalia">
        {kind === "company"
          ? "Eine Firma wird an ihrer Adresse aus dem Firmenverzeichnis erkannt. Mit Domain gilt das Recht für alle Adressen der Firma. Die Firma sieht diese Tickets in ihrem Portal."
          : "Mit Firma sieht die ganze Firma die Tickets dieser Person in ihrem Portal."}
      </p>
      <div className="tds-toolbar">
        <button type="submit" className="btn btn-primary" disabled={busy}>
          {busy ? <Spinner size="sm" /> : "Eintragen"}
        </button>
      </div>
    </form>
  );
}
