import SportsSummary from '@/components/sports-summary';
import type { SportsSummaryProps } from '@/components/sports-summary';

export default function Football(props: SportsSummaryProps) {
    return <SportsSummary {...props} sport="football" />;
}
