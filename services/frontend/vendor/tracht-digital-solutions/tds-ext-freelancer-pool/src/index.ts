import { defineExtension } from "@tracht-digital-labs/tds-frontend-contract";

/**
 * Freelancer pool. Freelancers sign up through the public form on the landing
 * page; the panel lists them, so a larger order can be staffed with more than
 * one developer. `freelancer-pool:read` gates the list and the widget,
 * `freelancer-pool:write` the status, the note and erasure.
 */
export default defineExtension({
  id: "freelancer-pool",
  name: "Freelancer-Pool",
  version: "0.1.0",
  permissions: [
    { id: "freelancer-pool:read", label: "Freelancer-Pool ansehen", group: "freelancer-pool" },
    { id: "freelancer-pool:write", label: "Freelancer-Pool bearbeiten", group: "freelancer-pool" },
  ],
  nav: [
    {
      id: "freelancer-pool",
      label: "Freelancer-Pool",
      href: "/freelancer-pool",
      icon: "users",
      group: "work",
      order: 40,
      permission: "freelancer-pool:read",
    },
  ],
  widgets: [
    {
      id: "freelancer-pool-new",
      title: "Neue Freelancer",
      island: "@tracht-digital-labs/tds-ext-freelancer-pool/widgets/Widget.astro",
      size: "sm",
      permission: "freelancer-pool:read",
      dataEndpoint: "/freelancer-pool/summary",
      order: 40,
    },
  ],
  routes: [
    {
      pattern: "/freelancer-pool",
      entrypoint: "@tracht-digital-labs/tds-ext-freelancer-pool/pages/Index.astro",
      permission: "freelancer-pool:read",
    },
  ],
  i18n: {
    de: { "freelancer-pool.title": "Freelancer-Pool", "freelancer-pool.new": "Neue Freelancer" },
    en: { "freelancer-pool.title": "Freelancer pool", "freelancer-pool.new": "New freelancers" },
  },
});
