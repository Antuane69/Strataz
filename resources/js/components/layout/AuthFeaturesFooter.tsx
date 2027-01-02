import {
    BellOutlined,
    FireOutlined,
    LineChartOutlined,
    TrophyOutlined,
} from '@ant-design/icons';

const items = [
    {
        icon: <LineChartOutlined />,
        text: 'Estadísticas deportivas',
    },
    {
        icon: <FireOutlined />,
        text: 'Análisis con IA',
    },
    {
        icon: <TrophyOutlined />,
        text: 'Pronósticos fundamentados',
    },
    {
        icon: <BellOutlined />,
        text: 'Fuentes y fechas de consulta',
    },
];

export default function AuthFeaturesFooter() {
    return (
        <footer className="border-t border-white/5 bg-canvas/95 px-5 py-4 backdrop-blur sm:px-8">
            <div className="mx-auto grid max-w-6xl gap-3 sm:grid-cols-2 xl:grid-cols-4">
                {items.map((item) => (
                    <div
                        key={item.text}
                        className="flex items-center justify-center gap-3 text-center text-xs text-white/65 sm:text-sm"
                    >
                        <span className="shrink-0 text-lg text-brand-400">
                            {item.icon}
                        </span>
                        {item.text}
                    </div>
                ))}
            </div>
        </footer>
    );
}
