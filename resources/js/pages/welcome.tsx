import SportsSummary from '@/components/sports-summary';
import type { SportsSummaryProps } from '@/components/sports-summary';

export default function Welcome(props: SportsSummaryProps) {
    return <SportsSummary {...props} sport="nfl" />;
}
