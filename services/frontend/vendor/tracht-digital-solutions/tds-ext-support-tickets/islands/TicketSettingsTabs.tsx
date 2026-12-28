import { useState } from "react";
import { TabPanel, Tabs } from "@tracht-digital-labs/tds-shared/components";
import AutoReplySettings from "./AutoReplySettings";
import ImapSettings from "./ImapSettings";
import NotificationSettings from "./NotificationSettings";
import SenderRights from "./SenderRights";

const TABS = [
  ["mailbox", "Postfach"],
  ["senders", "Berechtigungen"],
  ["replies", "Automatische Antworten"],
  ["notifications", "Benachrichtigungen"],
] as const;

type TabId = (typeof TABS)[number][0];

const PANELS: Record<TabId, () => React.JSX.Element> = {
  mailbox: ImapSettings,
  senders: SenderRights,
  replies: AutoReplySettings,
  notifications: NotificationSettings,
};

/**
 * The ticket settings, one subject per tab. A tab loads when it is first opened
 * and then stays mounted, so an unsaved form survives a look at another tab.
 */
export default function TicketSettingsTabs() {
  const [tab, setTab] = useState<TabId>("mailbox");
  const [opened, setOpened] = useState<ReadonlySet<TabId>>(new Set(["mailbox"]));

  const open = (id: TabId) => {
    setTab(id);
    setOpened((seen) => new Set(seen).add(id));
  };

  return (
    <div className="tds-stack">
      <Tabs tabs={TABS} value={tab} onChange={open} label="Ticket-Einstellungen" idPrefix="ticket-settings" />
      {TABS.map(([id]) => {
        const Panel = PANELS[id];
        return (
          <TabPanel key={id} idPrefix="ticket-settings" id={id} active={id === tab}>
            {opened.has(id) ? <Panel /> : null}
          </TabPanel>
        );
      })}
    </div>
  );
}
