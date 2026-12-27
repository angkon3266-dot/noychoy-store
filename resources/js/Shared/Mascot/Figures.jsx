// The shop's two little people, drawn here and moved by mascot.css.
//
// The girl (owner, 27 Dec 2026: "an animated girl figure … with a hat and saree
// looking at the customer waving. It will have a mood and character"): big head,
// small body, so her face reads at thumb size. She arrives in a hat and a
// marigold saree, and after sliding down its cloth wears a navy gown and a
// tiara (`outfit`). `face` is her expression, `pose` what her body is doing.
//
// The delivery boy carries what was just added to the cart in his backpack.
//
// Both are one <svg> in a 120 × 150 box, feet on the bottom edge. Every moving
// part is a <g> with a class; mascot.css turns and bobs them per [data-pose].
// Nothing in here listens for anything: they cannot be pressed.

const SKIN = '#eeb083';
const SKIN_SHADE = '#d9925f';
const HAIR = '#2b1a15';
const INK = '#3a1f18';
const NAVY = '#17283d';
const GOLD = '#f2b632';

/** Which eyes, mouth and brows make each mood. */
const FACES = {
    happy: ['open', 'smile'],
    joy: ['arc', 'open'],
    wink: ['wink', 'grin'],
    wow: ['wide', 'o'],
    love: ['heart', 'open'],
    plead: ['plead', 'frown', 'sad'],
    sad: ['open', 'frown', 'sad'],
    sleepy: ['half', 'yawn'],
    asleep: ['closed', 'tiny'],
    cheeky: ['wink', 'tongue', 'raise'],
    shy: ['arc', 'smile'],
    proud: ['arc', 'grin'],
};

export const MOODS = Object.keys(FACES);

function Eye({ kind, x, side }) {
    const y = 51;
    if (kind === 'wink') kind = side === 'l' ? 'arc' : 'open';
    switch (kind) {
        case 'arc':
            return <path d={`M${x - 4.6} ${y + 1.2}Q${x} ${y - 5.2} ${x + 4.6} ${y + 1.2}`} fill="none" stroke={INK} strokeWidth="2.3" strokeLinecap="round" />;
        case 'closed':
            return <path d={`M${x - 4.4} ${y - 0.6}Q${x} ${y + 4.2} ${x + 4.4} ${y - 0.6}`} fill="none" stroke={INK} strokeWidth="2.1" strokeLinecap="round" />;
        case 'heart':
            return <path transform={`translate(${x} ${y - 0.5}) scale(1.02)`} d="M0 4.6C-6.4 0.4-4.8-4.8-1.9-4.8-0.8-4.8 0-4 0-3.2 0-4 0.8-4.8 1.9-4.8 4.8-4.8 6.4 0.4 0 4.6Z" fill="#e8425a" />;
        case 'wide':
            return (
                <g>
                    <ellipse cx={x} cy={y} rx="5.3" ry="6.3" fill="#fff" stroke={INK} strokeWidth="1.3" />
                    <circle cx={x} cy={y + 0.4} r="2.7" fill={INK} />
                    <circle cx={x - 1} cy={y - 0.9} r="1" fill="#fff" />
                </g>
            );
        case 'plead':
            return (
                <g>
                    <ellipse cx={x} cy={y + 0.4} rx="5.4" ry="6.3" fill={INK} />
                    <circle cx={x - 1.7} cy={y - 2} r="2.3" fill="#fff" />
                    <circle cx={x + 2} cy={y + 2.4} r="1.3" fill="#fff" />
                    <path d={`M${x - 3.4} ${y + 4.6}q3.4 2.4 6.8 0`} fill="none" stroke="#bfe3ff" strokeWidth="1.3" strokeLinecap="round" />
                </g>
            );
        case 'half':
            return (
                <g>
                    <ellipse cx={x} cy={y + 1} rx="4.4" ry="4.6" fill={INK} />
                    <rect x={x - 6} y={y - 6} width="12" height="6.4" fill={SKIN} />
                    <path d={`M${x - 5} ${y + 0.4}h10`} stroke={INK} strokeWidth="1.9" strokeLinecap="round" />
                </g>
            );
        default:
            return (
                <g className="g-blink">
                    <ellipse cx={x} cy={y} rx="4.5" ry="5.6" fill={INK} />
                    <circle cx={x - 1.4} cy={y - 2} r="1.8" fill="#fff" />
                    <circle cx={x + 1.7} cy={y + 2} r="0.9" fill="#fff" opacity=".9" />
                    <path d={side === 'l' ? `M${x - 4.3} ${y - 3.2}l-2.3 -1.5` : `M${x + 4.3} ${y - 3.2}l2.3 -1.5`} stroke={INK} strokeWidth="1.3" strokeLinecap="round" />
                </g>
            );
    }
}

function Mouth({ kind }) {
    const line = { fill: 'none', stroke: '#7a2e22', strokeWidth: 1.9, strokeLinecap: 'round' };
    switch (kind) {
        case 'grin':
            return <path d="M53.6 60.4Q60 68.4 66.4 60.4Z" fill="#fff" stroke="#7a2e22" strokeWidth="1.6" strokeLinejoin="round" />;
        case 'open':
            return (
                <g>
                    <path d="M54.2 60.2Q60 70.4 65.8 60.2Z" fill="#7a2e22" />
                    <path d="M57 65.3q3 -2.3 6 0q-3 3 -6 0Z" fill="#f08a8f" />
                </g>
            );
        case 'o':
            return <ellipse cx="60" cy="63.4" rx="2.7" ry="3.3" fill="#7a2e22" />;
        case 'yawn':
            return <ellipse cx="60" cy="63.6" rx="3.4" ry="4.4" fill="#7a2e22" />;
        case 'frown':
            return <path d="M55.6 64.4Q60 60.4 64.4 64.4" {...line} />;
        case 'tiny':
            return <path d="M58.2 62.6q1.8 1.2 3.6 0" {...line} strokeWidth="1.6" />;
        case 'tongue':
            return (
                <g>
                    <path d="M54.4 60.4Q60 66.2 65.6 60.4" {...line} />
                    <path d="M59.6 63.4q3 5.4 5.4 -0.6Z" fill="#f08a8f" stroke="#7a2e22" strokeWidth="1" strokeLinejoin="round" />
                </g>
            );
        default:
            return <path d="M55.2 61Q60 66 64.8 61" {...line} />;
    }
}

function Face({ face = 'happy' }) {
    const [eyes, mouth, brows] = FACES[face] || FACES.happy;
    const blush = face === 'shy' || face === 'love' ? 0.75 : 0.5;
    const brow = { fill: 'none', stroke: HAIR, strokeWidth: 1.5, strokeLinecap: 'round' };
    return (
        <g>
            <ellipse cx="42.5" cy="58.2" rx="5" ry="2.9" fill="#f47f72" opacity={blush} />
            <ellipse cx="77.5" cy="58.2" rx="5" ry="2.9" fill="#f47f72" opacity={blush} />
            <Eye kind={eyes} x={48.5} side="l" />
            <Eye kind={eyes} x={71.5} side="r" />
            {brows === 'sad' ? (
                <><path d="M44 43.6q4.4 -2.6 8 -3.2" {...brow} /><path d="M76 43.6q-4.4 -2.6 -8 -3.2" {...brow} /></>
            ) : brows === 'raise' ? (
                <><path d="M44.4 42.8q4 -1.6 8 -0.4" {...brow} /><path d="M67.6 39.6q4 -2.2 8.2 0.2" {...brow} /></>
            ) : eyes === 'wide' || eyes === 'heart' ? (
                <><path d="M44.4 40.6q4 -2.2 8 -0.6" {...brow} /><path d="M67.6 40q4 -1.6 8 0.6" {...brow} /></>
            ) : null}
            <path d="M59 56.6q1 1 2 0" fill="none" stroke={SKIN_SHADE} strokeWidth="1.2" strokeLinecap="round" />
            <Mouth kind={mouth} />
        </g>
    );
}

/** A four-point twinkle. */
const Spark = ({ x, y, s = 1, className = '', fill = '#fbd77c' }) => (
    <path className={`g-spark ${className}`} transform={`translate(${x} ${y}) scale(${s})`} d="M0 -4Q0.7 -0.7 4 0Q0.7 0.7 0 4Q-0.7 0.7 -4 0Q-0.7 -0.7 0 -4Z" fill={fill} />
);

function Arm({ side, sleeve, gown }) {
    const x = side === 'l' ? 47.5 : 72.5;
    return (
        <g className={`g-arm g-arm-${side}`}>
            <rect x={x - 3.6} y="73" width="7.2" height="24" rx="3.6" fill={SKIN} />
            <circle cx={x} cy="97.4" r="4.2" fill={SKIN} />
            <path d={`M${x - 3.6} 90.4h7.2M${x - 3.6} 92.6h7.2`} stroke={GOLD} strokeWidth="1.1" />
            {gown
                ? <ellipse cx={x} cy="76" rx="5.6" ry="5" fill={sleeve} />
                : <path d={`M${x - 4.6} 72.4a4.6 4.6 0 0 1 9.2 0v7.4h-9.2Z`} fill={sleeve} />}
            {/* The hand mirror she admires herself in: shown by [data-pose="mirror"]. */}
            {side === 'r' && (
                <g className="g-mirror">
                    <rect x={x - 1.1} y="99" width="2.2" height="9" rx="1" fill={GOLD} />
                    <ellipse cx={x} cy="114" rx="6.6" ry="7.6" fill={GOLD} />
                    <ellipse cx={x} cy="114" rx="4.9" ry="5.9" fill="#d8efff" />
                    <path d={`M${x - 2.6} 112.4l3 -3.4`} stroke="#fff" strokeWidth="1.4" strokeLinecap="round" />
                </g>
            )}
        </g>
    );
}

export function Girl({ pose = 'idle', face = 'happy', outfit = 'saree', className = '', style }) {
    const gown = outfit === 'gown';
    return (
        <svg viewBox="0 0 120 150" className={`nc-fig nc-girl ${className}`} data-pose={pose} data-outfit={outfit} style={style} aria-hidden="true" focusable="false">
            <defs>
                <linearGradient id="ncg-saree" x1="0" y1="0" x2="0.3" y2="1"><stop offset="0" stopColor="#f9ae2e" /><stop offset="1" stopColor="#ee7a12" /></linearGradient>
                <linearGradient id="ncg-gown" x1="0" y1="0" x2="0.2" y2="1"><stop offset="0" stopColor="#2c4a78" /><stop offset="1" stopColor="#152640" /></linearGradient>
                <linearGradient id="ncg-hat" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stopColor="#fbe9c2" /><stop offset="1" stopColor="#ecc98a" /></linearGradient>
            </defs>
            <ellipse className="g-shadow" cx="60" cy="145" rx="24" ry="3.6" fill="#17283d" opacity=".16" />
            <g className="g-root">
                {/* The loose end of the saree, over her shoulder and down her back. */}
                {!gown && (
                    <g className="g-pallu">
                        <path d="M45 73C36 84 31 102 27 124l11 3.4C40.6 106 45 90 51 79Z" fill="url(#ncg-saree)" />
                        <path d="M27 124l11 3.4 -1 4.2 -11 -3.4Z" fill={NAVY} />
                        <path d="M27.2 126.2l10.8 3.3" stroke="#fbd77c" strokeWidth=".9" />
                    </g>
                )}
                <path className="g-hairback" d="M31 46C28 18 92 18 89 46c3 16 1 32 -5 42H36C30 78 28 62 31 46Z" fill={HAIR} />

                <g className="g-leg g-leg-l"><rect x="50" y="128" width="5.4" height="13" rx="2.6" fill={SKIN} /><ellipse cx="52" cy="142" rx="6.2" ry="3.5" fill={gown ? GOLD : NAVY} /></g>
                <g className="g-leg g-leg-r"><rect x="64.6" y="128" width="5.4" height="13" rx="2.6" fill={SKIN} /><ellipse cx="68" cy="142" rx="6.2" ry="3.5" fill={gown ? GOLD : NAVY} /></g>

                <g className="g-body">
                    <rect x="56" y="66" width="8" height="8" rx="3" fill={SKIN_SHADE} />
                    {gown ? (
                        <>
                            <path className="g-skirt" d="M48 86C40 98 25 122 22 135Q60 147 98 135C95 122 80 98 72 86Z" fill="url(#ncg-gown)" />
                            <path className="g-skirt" d="M52 88C48 104 44 124 43 139.600Q60 142 77 139.600C76 124 72 104 68 88Z" fill="#3a5c92" opacity=".42" />
                            <path d="M47.600 72.500Q60 77.500 72.400 72.500L73.200 88Q60 91.500 46.800 88Z" fill="#1c3050" />
                            <path d="M46.500 84.500Q60 88.500 73.500 84.500V89.500Q60 93.500 46.500 89.500Z" fill="#f38b18" />
                            <path d="M71 87l7.500 -3.600v8.400Zm0 0l6.400 6.600 -8.400 0.400Z" fill="#f38b18" />
                            <Spark x={38} y={116} s={0.8} /><Spark x={80} y={108} s={0.6} className="g-spark-b" /><Spark x={62} y={128} s={0.7} className="g-spark-c" /><Spark x={88} y={128} s={0.5} />
                            <path d="M52.500 78q7.500 5 15 0" fill="none" stroke={GOLD} strokeWidth="1.2" strokeLinecap="round" /><circle cx="60" cy="81.400" r="1.500" fill="#fbd77c" />
                        </>
                    ) : (
                        <>
                            <path className="g-skirt" d="M47 86C44 100 37 122 34 135Q60 144 86 135C83 122 76 100 73 86Z" fill="url(#ncg-saree)" />
                            <path className="g-skirt" d="M34 135Q60 144 86 135l1.200 5.200Q60 149.500 32.800 140.200Z" fill={NAVY} />
                            <path className="g-skirt" d="M33.600 137.400Q60 146.400 86.400 137.400" fill="none" stroke="#fbd77c" strokeWidth="1" />
                            <path className="g-skirt" d="M56 92c-1 14 -3 30 -5 44M61 92c0 14 0 30 0 46M66 92c1 14 3 30 5 44" fill="none" stroke="#d9690c" strokeWidth=".9" opacity=".7" />
                            <path d="M47 72.500Q60 68.500 73 72.500L74 88Q60 91 46 88Z" fill={NAVY} />
                            {/* The drape across her front, hip to shoulder. */}
                            <path d="M74 99C64 93 53 84 44.500 75l4.500 -4.500C56 78 66 85 75.500 89.500Z" fill="#fbb53a" />
                            <path d="M74.600 97.200C64.600 91.200 54 82.600 45.800 73.800" fill="none" stroke={NAVY} strokeWidth="1.600" />
                            <path d="M52.500 78q7.500 4.500 15 0" fill="none" stroke={GOLD} strokeWidth="1.200" strokeLinecap="round" />
                        </>
                    )}
                </g>

                <g className="g-head">
                    <circle cx="33.600" cy="52" r="4.200" fill={SKIN} /><circle cx="86.400" cy="52" r="4.200" fill={SKIN} />
                    <g className="g-earring"><circle cx="33.200" cy="57.200" r="1.500" fill={GOLD} /><path d="M29.800 62.600q3.400 -5.200 6.800 0Z" fill={GOLD} /><circle cx="31" cy="63.800" r=".9" fill="#fbd77c" /><circle cx="33.200" cy="64.400" r=".9" fill="#fbd77c" /><circle cx="35.400" cy="63.800" r=".9" fill="#fbd77c" /></g>
                    <g className="g-earring g-earring-r"><circle cx="86.800" cy="57.200" r="1.500" fill={GOLD} /><path d="M83.400 62.600q3.400 -5.200 6.800 0Z" fill={GOLD} /><circle cx="84.600" cy="63.800" r=".9" fill="#fbd77c" /><circle cx="86.800" cy="64.400" r=".9" fill="#fbd77c" /><circle cx="89" cy="63.800" r=".9" fill="#fbd77c" /></g>
                    <ellipse cx="60" cy="48" rx="26.500" ry="24.500" fill={SKIN} />
                    <Face face={face} />
                    {/* Fringe, swept to one side. */}
                    <path d="M33.200 46C31 24 52 17 62 19.500 78 17 91 28 87.500 47 84.500 38.500 77 33 67.500 32 61 39 46.500 43.500 33.200 46Z" fill={HAIR} />
                    <path d="M40 31q9 -8 22 -7" fill="none" stroke="#5a3a30" strokeWidth="1.300" strokeLinecap="round" opacity=".7" />
                    <circle cx="60" cy="41.200" r="1.400" fill="#cf2e2e" />
                    {gown ? (
                        <g className="g-tiara">
                            <path d="M45 23l4.500 -8 5 6.500L60 10.500l5.500 11 5 -6.500 4.500 8Q60 27 45 23Z" fill={GOLD} stroke="#d99a1c" strokeWidth=".7" strokeLinejoin="round" />
                            <circle cx="60" cy="17" r="1.700" fill="#e8425a" /><circle cx="50.500" cy="20.500" r="1" fill="#fff" /><circle cx="69.500" cy="20.500" r="1" fill="#fff" />
                        </g>
                    ) : (
                        <g className="g-hat">
                            <ellipse cx="60" cy="26.500" rx="41" ry="9.200" fill="url(#ncg-hat)" stroke="#dcb774" strokeWidth=".8" />
                            <path d="M39.500 26C38 6 82 6 80.500 26Q60 31.500 39.500 26Z" fill="url(#ncg-hat)" stroke="#dcb774" strokeWidth=".8" />
                            <path d="M39.400 21.500Q60 27.500 80.600 21.500L80.500 26Q60 31.500 39.500 26Z" fill="#f38b18" />
                            <circle cx="74.500" cy="24" r="3.300" fill="#fff" /><circle cx="74.500" cy="24" r="1.500" fill={GOLD} />
                        </g>
                    )}
                </g>

                {/* After the head: a raised hand shows beside her face, not behind it. */}
                <Arm side="l" sleeve={gown ? '#2c4a78' : NAVY} gown={gown} />
                <Arm side="r" sleeve={gown ? '#2c4a78' : NAVY} gown={gown} />
            </g>
        </svg>
    );
}

/** The boy who runs the piece to the cart. `face` as the girl's. */
export function Boy({ pose = 'idle', face = 'happy', className = '', style }) {
    return (
        <svg viewBox="0 0 120 150" className={`nc-fig nc-boy ${className}`} data-pose={pose} style={style} aria-hidden="true" focusable="false">
            <ellipse className="g-shadow" cx="60" cy="145" rx="22" ry="3.400" fill="#17283d" opacity=".16" />
            <g className="g-root">
                {/* The backpack, seen past his shoulder. */}
                <g className="g-pack">
                    <rect x="66" y="70" width="26" height="33" rx="8" fill="#f38b18" />
                    <rect x="70.500" y="84" width="17" height="12" rx="3.500" fill="#fbb53a" />
                    <path d="M67 77.500h24" stroke="#d9690c" strokeWidth="1.400" />
                </g>
                <g className="g-leg g-leg-l"><rect x="50.200" y="108" width="7.600" height="26" rx="3.800" fill={SKIN} /><rect x="49.200" y="104" width="9.600" height="12" rx="3" fill="#22364f" /><ellipse cx="54" cy="137.500" rx="7" ry="4.200" fill="#f38b18" /><path d="M48.500 139.400h11" stroke="#fff" strokeWidth="1.300" /></g>
                <g className="g-leg g-leg-r"><rect x="62.200" y="108" width="7.600" height="26" rx="3.800" fill={SKIN} /><rect x="61.200" y="104" width="9.600" height="12" rx="3" fill="#22364f" /><ellipse cx="66" cy="137.500" rx="7" ry="4.200" fill="#f38b18" /><path d="M60.500 139.400h11" stroke="#fff" strokeWidth="1.300" /></g>
                <g className="g-body">
                    <rect x="56" y="66" width="8" height="8" rx="3" fill={SKIN_SHADE} />
                    <path d="M46 76a7 7 0 0 1 7 -7h14a7 7 0 0 1 7 7v28a5 5 0 0 1 -5 5H51a5 5 0 0 1 -5 -5Z" fill={NAVY} />
                    <path d="M52.500 69.500v39M67.500 69.500v39" stroke="#f38b18" strokeWidth="2.600" strokeLinecap="round" />
                    <path d="M55 96h10" stroke="#fbd77c" strokeWidth="1.400" strokeLinecap="round" />
                </g>
                <g className="g-head">
                    <circle cx="33.600" cy="52" r="4.200" fill={SKIN} /><circle cx="86.400" cy="52" r="4.200" fill={SKIN} />
                    <ellipse cx="60" cy="48" rx="26.500" ry="24.500" fill={SKIN} />
                    <Face face={face} />
                    <path d="M33.400 44C31 22 89 22 86.600 44 80 36 70 33.500 60 33.500S40 36 33.400 44Z" fill={HAIR} />
                    {/* Cap, peak to one side. */}
                    <path d="M35 34C35 10 85 10 85 34Q60 27 35 34Z" fill="#f38b18" />
                    <path d="M35 34Q22 33 14.500 39.500 27 42 40 37.500Z" fill="#d9690c" />
                    <path d="M40 31.500Q60 25 80 31.500" fill="none" stroke="#fbd77c" strokeWidth="1.400" />
                    <circle cx="60" cy="13.500" r="2.200" fill="#fbd77c" />
                </g>
                <g className="g-arm g-arm-l"><rect x="43.900" y="73" width="7.200" height="24" rx="3.600" fill={SKIN} /><path d="M42.900 72.400a4.600 4.600 0 0 1 9.200 0v11h-9.200Z" fill={NAVY} /><circle cx="47.500" cy="97.400" r="4.200" fill={SKIN} /></g>
                <g className="g-arm g-arm-r"><rect x="68.900" y="73" width="7.200" height="24" rx="3.600" fill={SKIN} /><path d="M67.900 72.400a4.600 4.600 0 0 1 9.200 0v11h-9.200Z" fill={NAVY} /><circle cx="72.500" cy="97.400" r="4.200" fill={SKIN} /></g>
            </g>
        </svg>
    );
}
