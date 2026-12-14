/**
 * The drawings on the "How to style it" notes (owner, 2026-12-14: "on how to
 * style — can add some visuals?").
 *
 * One small line drawing per note, built from a handful of parts — a figure
 * from the shoulders up, a forearm, a ring, three garments — so the picture
 * always shows what the words beside it say: studs under a high neckline, a
 * pendant in a V-neck, a bracelet beside a watch, a kurti for every day.
 *
 * The jewellery is drawn in the piece's own colours: `metal` is its tone
 * (gold, rose gold or silver) and `stones` the colour of each stone it has,
 * both worked out on the server (App\Support\Storefront\StyleGuide). The
 * figure has no face on purpose; it is a diagram, not a model.
 *
 * Decorative: every drawing is aria-hidden, the note's text says it all.
 */

const INK = '#22222a';
const line = { fill: 'none', stroke: INK, strokeWidth: 1.5, strokeLinecap: 'round', strokeLinejoin: 'round' };

function Frame({ children }) {
    return (
        <svg viewBox="0 0 200 120" className="h-full w-full" aria-hidden="true" focusable="false">
            {children}
        </svg>
    );
}

/** A set stone: a round in the stone's colour, held in the metal's. */
function Stone({ x, y, r = 3.2, fill, metal }) {
    return (
        <>
            <circle cx={x} cy={y} r={r} fill={fill} stroke={metal} strokeWidth="1.3" />
            <path d={`M${x - r * 0.45} ${y - r * 0.35} L${x} ${y - r * 0.7} L${x + r * 0.45} ${y - r * 0.35}`} fill="none" stroke="#fff" strokeWidth="0.8" strokeLinecap="round" opacity="0.9" />
        </>
    );
}

const Teardrop = ({ x, y, h = 12, fill, metal }) => (
    <path d={`M${x} ${y} C${x - h * 0.42} ${y + h * 0.5} ${x - h * 0.3} ${y + h} ${x} ${y + h} C${x + h * 0.3} ${y + h} ${x + h * 0.42} ${y + h * 0.5} ${x} ${y} Z`} fill={fill} stroke={metal} strokeWidth="1.3" strokeLinejoin="round" />
);

const Sparkle = ({ x, y, s = 5, color }) => (
    <path d={`M${x} ${y - s} L${x + s * 0.28} ${y - s * 0.28} L${x + s} ${y} L${x + s * 0.28} ${y + s * 0.28} L${x} ${y + s} L${x - s * 0.28} ${y + s * 0.28} L${x - s} ${y} L${x - s * 0.28} ${y - s * 0.28} Z`} fill={color} />
);

/**
 * Shoulders up, from the front, hair pinned up so the ears show.
 *   neckline: v | scoop | wide | high
 *   ears:     stud | hoop | drop
 *   neck:     pendant | layered | choker | statement | chain
 */
function Bust({ neckline = 'scoop', ears, neck, metal, stones }) {
    const s = (i) => stones[i % stones.length];
    const necklines = {
        v: 'M66 83 L100 117 L134 83',
        scoop: 'M62 84 C70 112 130 112 138 84',
        wide: 'M52 88 C72 106 128 106 148 88',
        high: 'M88 73 C94 79 106 79 112 73',
    };

    return (
        <Frame>
            {/* hair, pinned up */}
            <circle cx="100" cy="9" r="8" {...line} />
            <path d="M81 33 C79 12 121 12 119 33" {...line} />
            {/* face, neck, shoulders */}
            <path d="M81 33 C81 50 90 59 100 59 C110 59 119 50 119 33" {...line} />
            <path d="M92 56 V69 C92 80 54 82 42 96 C37 102 35 110 35 120" {...line} />
            <path d="M108 56 V69 C108 80 146 82 158 96 C163 102 165 110 165 120" {...line} />
            <path d={necklines[neckline]} {...line} strokeDasharray={neckline === 'high' ? undefined : '1 4.5'} />
            {neckline === 'high' && <path d="M88 73 C82 78 70 80 62 84 M112 73 C118 78 130 80 138 84" {...line} strokeDasharray="1 4.5" />}

            {ears === 'stud' && [80.5, 119.5].map((x, i) => <Stone key={x} x={x} y={43} r={3.4} fill={s(i)} metal={metal} />)}
            {ears === 'hoop' && [79.5, 120.5].map((x) => <circle key={x} cx={x} cy={50} r="7" fill="none" stroke={metal} strokeWidth="2" />)}
            {ears === 'drop' && [80.5, 119.5].map((x, i) => (
                <g key={x}>
                    <Stone x={x} y={43} r={2.4} fill={s(i + 1)} metal={metal} />
                    <path d={`M${x} 45.5 V49`} stroke={metal} strokeWidth="1.3" />
                    <Teardrop x={x} y={49} h={13} fill={s(i)} metal={metal} />
                </g>
            ))}

            {neck === 'chain' && <path d="M92 65 C90 80 96 86 100 87 C104 86 110 80 108 65" fill="none" stroke={metal} strokeWidth="1.3" />}
            {(neck === 'pendant' || neck === 'layered') && (
                <>
                    <path d="M92 65 C89 84 96 92 100 94 C104 92 111 84 108 65" fill="none" stroke={metal} strokeWidth="1.3" />
                    <Teardrop x={100} y={94} h={10} fill={s(0)} metal={metal} />
                </>
            )}
            {neck === 'layered' && (
                <>
                    <path d="M92 64 C91 74 96 79 100 80 C104 79 109 74 108 64" fill="none" stroke={metal} strokeWidth="1.3" />
                    <circle cx="100" cy="81.5" r="2" fill={metal} />
                </>
            )}
            {neck === 'choker' && (
                <>
                    <path d="M92 62 C95 67 105 67 108 62" fill="none" stroke={metal} strokeWidth="3.4" strokeLinecap="round" />
                    <Stone x={100} y={66} r={3} fill={s(0)} metal={metal} />
                </>
            )}
            {neck === 'statement' && (
                <>
                    <path d="M90 66 C83 92 117 92 110 66" fill="none" stroke={metal} strokeWidth="1.5" />
                    {[[88.6, 76], [92.4, 83.6], [100, 86.4], [107.6, 83.6], [111.4, 76]].map(([x, y], i) => <Stone key={x} x={x} y={y} r={3.3} fill={s(i)} metal={metal} />)}
                    <Teardrop x={100} y={90} h={10} fill={s(1)} metal={metal} />
                </>
            )}
        </Frame>
    );
}

/** A forearm, wrist to the right. watch: a watch further up the arm. */
function Wrist({ kind = 'bracelet', watch = false, metal, stones }) {
    const s = (i) => stones[i % stones.length];
    const band = (x) => `M${x} 47.5 C${x + 8} 56 ${x + 8} 68 ${x} 76.5`;

    return (
        <Frame>
            <path d="M0 40 C70 40 130 46 200 50" {...line} />
            <path d="M0 84 C70 84 130 78 200 74" {...line} />
            {/* a sleeve pushed up */}
            <path d="M22 38 C30 52 30 72 22 86" {...line} strokeDasharray="1 4.5" />

            {watch && (
                <>
                    <path d="M80 43 C87 52 87 72 80 81 M98 44 C105 53 105 72 98 80" {...line} />
                    <rect x="81" y="51" width="23" height="22" rx="6" fill="#fff" stroke={INK} strokeWidth="1.5" />
                    <path d="M92.5 57 V62.5 L96 65" {...line} strokeWidth="1.2" />
                </>
            )}

            {kind === 'slim' && <path d={band(150)} fill="none" stroke={metal} strokeWidth="2.2" strokeLinecap="round" />}
            {kind === 'bangle' && [136, 148, 160].map((x, i) => <path key={x} d={band(x)} fill="none" stroke={metal} strokeWidth={i === 1 ? 3.4 : 2} strokeLinecap="round" />)}
            {kind === 'bracelet' && (
                <>
                    <path d={band(150)} fill="none" stroke={metal} strokeWidth="1.6" />
                    {[[153.6, 53.5], [156, 62], [153.6, 70.5]].map(([x, y], i) => <Stone key={y} x={x} y={y} r={3.2} fill={s(i)} metal={metal} />)}
                </>
            )}
            {kind === 'tennis' && (
                <>
                    <path d={band(150)} fill="none" stroke={metal} strokeWidth="1.6" />
                    {[[151.6, 50], [154.6, 55.6], [156, 62], [154.6, 68.4], [151.6, 74]].map(([x, y], i) => <Stone key={y} x={x} y={y} r={2.7} fill={s(i)} metal={metal} />)}
                </>
            )}
            {kind === 'mens' && <path d={band(150)} fill="none" stroke={metal} strokeWidth="4.2" strokeLinecap="round" strokeDasharray="0.1 6" />}
        </Frame>
    );
}

/** Rings, seen from the front. bold: one large stone with a halo. bands: slim rings beside it. */
function Rings({ bold = false, bands = 2, metal, stones }) {
    const s = (i) => stones[i % stones.length];
    const band = (x, y, r, w = 1.5) => <ellipse cx={x} cy={y} rx={r} ry={r * 1.08} fill="none" stroke={metal} strokeWidth={w} />;

    return (
        <Frame>
            {bands >= 1 && band(52, 70, 17)}
            {bands >= 2 && band(148, 70, 17)}
            {band(100, 72, 24, 2.4)}
            {bold ? (
                <>
                    {[[100, 30], [112, 36], [117, 47], [88, 36], [83, 47]].map(([x, y]) => <circle key={`${x}-${y}`} cx={x} cy={y} r="2.4" fill="#fff" stroke={metal} strokeWidth="1.2" />)}
                    <ellipse cx="100" cy="46" rx="10.5" ry="12" fill={s(0)} stroke={metal} strokeWidth="1.5" />
                    <path d="M94.5 41 L100 37 L105.5 41" fill="none" stroke="#fff" strokeWidth="1" strokeLinecap="round" />
                </>
            ) : (
                <Stone x={100} y={44} r={7.5} fill={s(0)} metal={metal} />
            )}
        </Frame>
    );
}

function Ankle({ metal, stones }) {
    return (
        <Frame>
            <path d="M88 0 C88 34 86 58 82 72 C78 86 84 98 98 100 L176 100 C185 100 187 92 179 88 C152 80 126 76 116 60 C110 46 112 20 112 0" {...line} />
            <path d="M84 66 C94 75 108 73 117 62" fill="none" stroke={metal} strokeWidth="1.6" />
            <Teardrop x={100} y={72.5} h={8} fill={stones[0]} metal={metal} />
        </Frame>
    );
}

/** What to wear it with: a kurti for every day, a dress for the evening, a lehenga for a wedding. */
function Outfit({ kind, metal }) {
    return (
        <Frame>
            {kind === 'everyday' && (
                <>
                    <path d="M84 16 L60 24 L40 58 L54 65 L67 44 L63 108 L137 108 L133 44 L146 65 L160 58 L140 24 L116 16" {...line} />
                    <path d="M84 16 C90 27 110 27 116 16 M100 24 V54" {...line} />
                    <circle cx="100" cy="34" r="1.3" fill={INK} /><circle cx="100" cy="44" r="1.3" fill={INK} />
                    <path d="M63 100 H137" {...line} strokeDasharray="1 4.5" />
                </>
            )}
            {kind === 'party' && (
                <>
                    <path d="M86 10 L84 28 C77 42 84 52 87 58 L56 110 L144 110 L113 58 C116 52 123 42 116 28 L114 10" {...line} />
                    <path d="M84 28 C92 37 108 37 116 28 M87 58 H113" {...line} />
                    <path d="M92 62 L78 108 M100 60 V108 M108 62 L122 108" {...line} strokeDasharray="1 4.5" />
                    <Sparkle x={42} y={34} s={6} color={metal} /><Sparkle x={158} y={52} s={4.5} color={metal} /><Sparkle x={150} y={22} s={3} color={metal} />
                </>
            )}
            {kind === 'bridal' && (
                <>
                    <path d="M80 10 H120 L133 27 L124 33 L120 27 V44 H80 V27 L76 33 L67 27 Z" {...line} />
                    <path d="M80 10 C90 22 110 22 120 10" {...line} />
                    <path d="M82 50 H118 L158 110 H42 Z" {...line} />
                    <path d="M50 99 H150" fill="none" stroke={metal} strokeWidth="2.2" strokeLinecap="round" />
                    <path d="M92 52 L80 97 M100 52 V97 M108 52 L120 97" {...line} strokeDasharray="1 4.5" />
                    {[62, 81, 100, 119, 138].map((x) => <circle key={x} cx={x} cy={104.5} r="1.5" fill={metal} />)}
                    <Sparkle x={40} y={30} s={6} color={metal} /><Sparkle x={160} y={40} s={4.5} color={metal} /><Sparkle x={150} y={16} s={3} color={metal} />
                </>
            )}
        </Frame>
    );
}

/**
 * Which drawing each note gets. `wear` shows the piece where the note says
 * to wear it; `pair` shows it beside what the note says to pair it with.
 */
const WEAR = {
    stud: (p) => <Bust {...p} ears="stud" neckline="high" />,
    hoop: (p) => <Bust {...p} ears="hoop" neckline="scoop" />,
    drop: (p) => <Bust {...p} ears="drop" neckline="wide" />,
    earring: (p) => <Bust {...p} ears="drop" neckline="wide" />,
    pendant: (p) => <Bust {...p} neck="pendant" neckline="v" />,
    choker: (p) => <Bust {...p} neck="choker" neckline="wide" />,
    necklace: (p) => <Bust {...p} neck="statement" neckline="scoop" />,
    set: (p) => <Bust {...p} neck="statement" ears="drop" neckline="wide" />,
    ring: (p) => <Rings {...p} bands={2} />,
    ring_statement: (p) => <Rings {...p} bold bands={0} />,
    bracelet: (p) => <Wrist {...p} kind="bracelet" />,
    tennis: (p) => <Wrist {...p} kind="tennis" />,
    bangle: (p) => <Wrist {...p} kind="bangle" />,
    mens_bracelet: (p) => <Wrist {...p} kind="mens" />,
    anklet: (p) => <Ankle {...p} />,
};

const PAIR = {
    stud: (p) => <Bust {...p} ears="stud" neck="statement" neckline="scoop" />,
    hoop: (p) => <Bust {...p} ears="hoop" neck="pendant" neckline="v" />,
    drop: (p) => <Bust {...p} ears="drop" neck="chain" neckline="scoop" />,
    earring: (p) => <Bust {...p} ears="drop" neck="chain" neckline="scoop" />,
    pendant: (p) => <Bust {...p} neck="layered" ears="stud" neckline="v" />,
    choker: (p) => <Bust {...p} neck="choker" ears="stud" neckline="wide" />,
    necklace: (p) => <Bust {...p} neck="statement" ears="stud" neckline="scoop" />,
    // "add very little: a slim bangle or a single ring"
    set: (p) => <Wrist {...p} kind="slim" />,
    ring: (p) => <Rings {...p} bands={1} />,
    ring_statement: (p) => <Rings {...p} bold bands={2} />,
    bracelet: (p) => <Wrist {...p} kind="bracelet" watch />,
    tennis: (p) => <Wrist {...p} kind="tennis" watch />,
    bangle: (p) => <Wrist {...p} kind="bangle" />,
    mens_bracelet: (p) => <Wrist {...p} kind="mens" watch />,
    anklet: (p) => <Ankle {...p} />,
};

export default function StyleArt({ tip, metal = '#8E97A1', stones }) {
    const paint = { metal, stones: stones?.length ? stones : ['#EEF4F8'] };

    if (tip.key === 'occasion') return <Outfit kind={tip.art} metal={metal} />;

    const draw = (tip.key === 'pair' ? PAIR : WEAR)[tip.art];

    return draw ? draw(paint) : null;
}

/** Whether a note has a drawing at all, so the card can leave the space out. */
export function hasStyleArt(tip) {
    if (tip.key === 'occasion') return ['everyday', 'party', 'bridal'].includes(tip.art);
    if (tip.key === 'wear') return tip.art in WEAR;
    if (tip.key === 'pair') return tip.art in PAIR;

    return false;
}
