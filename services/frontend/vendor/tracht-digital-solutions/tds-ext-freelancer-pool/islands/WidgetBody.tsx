import { SummaryMetric } from "@tracht-digital-labs/tds-shared/components";

/** "Neue Freelancer" widget body: the count of sign-ups still marked new. */
export default function NewFreelancerCount() {
  return (
    <SummaryMetric<{ new?: number }>
      endpoint="/freelancer-pool/summary"
      value={(d) => Number(d.new ?? 0)}
    />
  );
}
