// The shop's two little people, drawn here and moved by mascot.css.
//
// The girl (owner, 27 Dec 2026: "an animated girl figure … with a hat and saree
// looking at the customer waving. It will have a mood and character"): big head,
// small body, so her face reads at thumb size. She arrives in a hat and a
// marigold saree, and after sliding down its cloth wears a navy gown and a
// tiara (`outfit`). `face` is her expression, `pose` what her body is doing.
//
// She is modelled, not flat (owner, same day: "give her a 3D form"): every
// surface is a gradient lit from the top left, with a shadow under the chin, a
// gloss on the hair and a soft shadow on the ground. Still one small <svg>, so
// she costs the page nothing a picture would.
//
// The delivery boy carries what was just added to the cart in his backpack.
//
// Both are a 120 × 150 box, feet on the bottom edge. Every moving part is two
// groups: the outer one holds the posture and eases from one to the next, the
// inner `.w` carries the small repeating movement on top (mascot.css). That is
// what lets her go from leaning to waving without snapping. Nothing in here
// listens for anything: they cannot be pressed.

const HAIR = '#2b1a15';
const INK = '#2f1812';
const NAVY = '#17283d';
const GOLD = 'url(#ncg-gold)';
const SKIN = 'url(#ncg-skin)';
const LIMB = 'url(#ncg-limb)';

/** Which eyes, mouth and brows make each mood. */
const FACES = {
    happy: ['open', 'smile'],
    joy: ['arc', 'open'],
    wink: ['wink', 'grin'],
    wow: ['wide', 'o', 'up'],
    love: ['heart', 'open', 'up'],
    plead: ['plead', 'frown', 'sad'],
    sad: ['open', 'frown', 'sad'],
    sleepy: ['half', 'yawn'],
    asleep: ['closed', 'tiny'],
    cheeky: ['wink', 'tongue', 'raise'],
    shy: ['arc', 'smile'],
    proud: ['arc', 'grin'],
    curious: ['open', 'tiny', 'raise'],
    giving: ['open', 'grin', 'up'],
    dizzy: ['spiral', 'yawn', 'sad'],
    cross: ['open', 'frown', 'angry'],
};

export const MOODS = Object.keys(FACES);

/** The gradients both figures are painted with. */
function Paint() {
    return (
        <defs>
            <radialGradient id="ncg-skin" cx=".36" cy=".3" r=".82"><stop offset="0" stopColor="#ffdcb8" /><stop offset=".55" stopColor="#f1b386" /><stop offset="1" stopColor="#cd8552" /></radialGradient>
            <linearGradient id="ncg-limb" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stopColor="#fbcca5" /><stop offset=".55" stopColor="#eeb083" /><stop offset="1" stopColor="#cb8553" /></linearGradient>
            <radialGradient id="ncg-hair" cx=".34" cy=".2" r=".95"><stop offset="0" stopColor="#70483a" /><stop offset=".42" stopColor="#321e17" /><stop offset="1" stopColor="#130a07" /></radialGradient>
            <linearGradient id="ncg-saree" x1="0" y1="0" x2="1" y2=".35"><stop offset="0" stopColor="#ffd470" /><stop offset=".48" stopColor="#f69a1c" /><stop offset="1" stopColor="#bd5a05" /></linearGradient>
            <linearGradient id="ncg-gown" x1="0" y1="0" x2="1" y2=".3"><stop offset="0" stopColor="#5580c6" /><stop offset=".42" stopColor="#274475" /><stop offset="1" stopColor="#0e1a30" /></linearGradient>
            <linearGradient id="ncg-navy" x1="0" y1="0" x2="1" y2=".4"><stop offset="0" stopColor="#3a5788" /><stop offset=".5" stopColor="#1c3050" /><stop offset="1" stopColor="#0d1829" /></linearGradient>
            <linearGradient id="ncg-gold" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stopColor="#fff2b6" /><stop offset=".5" stopColor="#f2b632" /><stop offset="1" stopColor="#b3730a" /></linearGradient>
            <linearGradient id="ncg-hat" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stopColor="#fffaea" /><stop offset=".6" stopColor="#f1d59c" /><stop offset="1" stopColor="#cfa35c" /></linearGradient>
            <linearGradient id="ncg-orange" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stopColor="#ffb648" /><stop offset=".55" stopColor="#f38b18" /><stop offset="1" stopColor="#bf5c06" /></linearGradient>
            <radialGradient id="ncg-iris" cx=".4" cy=".35" r=".75"><stop offset="0" stopColor="#9a6a48" /><stop offset=".6" stopColor="#4a2a1c" /><stop offset="1" stopColor="#1d0e09" /></radialGradient>
            <radialGradient id="ncg-blush" cx=".5" cy=".5" r=".5"><stop offset="0" stopColor="#ff6f78" stopOpacity=".75" /><stop offset="1" stopColor="#ff6f78" stopOpacity="0" /></radialGradient>
            <radialGradient id="ncg-ground" cx=".5" cy=".5" r=".5"><stop offset="0" stopColor="#0d1829" stopOpacity=".34" /><stop offset=".6" stopColor="#0d1829" stopOpacity=".12" /><stop offset="1" stopColor="#0d1829" stopOpacity="0" /></radialGradient>
            <radialGradient id="ncg-glass" cx=".35" cy=".3" r=".8"><stop offset="0" stopColor="#fff" /><stop offset="1" stopColor="#bfe2ff" /></radialGradient>
        </defs>
    );
}

function Eye({ kind, x, side }) {
    const y = 51;
    if (kind === 'wink') kind = side === 'l' ? 'arc' : 'open';
    const lash = side === 'l' ? `M${x - 5.2} ${y - 2.6}l-2.4 -1.7` : `M${x + 5.2} ${y - 2.6}l2.4 -1.7`;
    switch (kind) {
        case 'spiral':
            return (
                <g>
                    <ellipse cx={x} cy={y + 0.4} rx="5" ry="5.4" fill="#fff" />
                    <path className="g-spin" style={{ transformOrigin: `${x}px ${y + 0.4}px` }} d={`M${x} ${y + 0.1}a1.1 1.1 0 1 1 -1.1 1.1a2.3 2.3 0 1 1 2.3 2.3a3.6 3.6 0 1 1 -3.6 -3.6`} fill="none" stroke={INK} strokeWidth="1.3" strokeLinecap="round" />
                </g>
            );
        case 'arc':
            return <path d={`M${x - 4.8} ${y + 1.4}Q${x} ${y - 5.6} ${x + 4.8} ${y + 1.4}`} fill="none" stroke={INK} strokeWidth="2.4" strokeLinecap="round" />;
        case 'closed':
            return <path d={`M${x - 4.6} ${y - 0.4}Q${x} ${y + 4.4} ${x + 4.6} ${y - 0.4}`} fill="none" stroke={INK} strokeWidth="2.2" strokeLinecap="round" />;
        case 'heart':
            return (
                <g className="g-pulse">
                    <path transform={`translate(${x} ${y - 0.5}) scale(1.08)`} d="M0 4.6C-6.4 0.4-4.8-4.8-1.9-4.8-0.8-4.8 0-4 0-3.2 0-4 0.8-4.8 1.9-4.8 4.8-4.8 6.4 0.4 0 4.6Z" fill="#e8425a" />
                    <circle cx={x - 2} cy={y - 2.6} r="1" fill="#fff" opacity=".85" />
                </g>
            );
        case 'half':
            return (
                <g>
                    <ellipse cx={x} cy={y + 0.8} rx="5" ry="5.2" fill="#fff" />
                    <circle cx={x} cy={y + 2} r="3.5" fill="url(#ncg-iris)" />
                    <path d={`M${x - 6} ${y - 5.6}h12v6.4h-12Z`} fill="#eeb083" />
                    <path d={`M${x - 5.4} ${y + 0.8}h10.8`} stroke={INK} strokeWidth="2.1" strokeLinecap="round" />
                </g>
            );
        default: {
            // open · wide · plead: the same eye, more or less of it.
            const wide = kind === 'wide';
            const plead = kind === 'plead';
            const rx = wide ? 5.9 : 5.3;
            const ry = wide ? 7 : 6.3;
            const iris = plead ? 4.9 : wide ? 3.4 : 4.2;
            return (
                <g className={plead || wide ? '' : 'g-blink'}>
                    <ellipse cx={x} cy={y} rx={rx} ry={ry} fill="#fff" />
                    <ellipse cx={x} cy={y - ry * 0.55} rx={rx} ry={ry * 0.5} fill="#b9c4d6" opacity=".35" />
                    <g className="g-iris">
                        <circle cx={x} cy={y + 0.5} r={iris} fill="url(#ncg-iris)" />
                        <circle cx={x} cy={y + 0.5} r={iris * 0.46} fill="#120805" />
                        <circle cx={x - iris * 0.4} cy={y - iris * 0.42} r={plead ? 2 : 1.55} fill="#fff" />
                        <circle cx={x + iris * 0.42} cy={y + iris * 0.6} r={plead ? 1.2 : 0.75} fill="#fff" opacity=".9" />
                    </g>
                    <path d={`M${x - rx} ${y - 1.2}Q${x} ${y - ry - 2.2} ${x + rx} ${y - 1.2}`} fill="none" stroke={INK} strokeWidth="1.9" strokeLinecap="round" />
                    <path d={lash} stroke={INK} strokeWidth="1.4" strokeLinecap="round" />
                    {plead && <path d={`M${x - 3.6} ${y + ry - 0.6}q3.6 2.2 7.2 0`} fill="none" stroke="#bfe3ff" strokeWidth="1.4" strokeLinecap="round" />}
                </g>
            );
        }
    }
}

function Mouth({ kind }) {
    const line = { fill: 'none', stroke: '#8a2f24', strokeWidth: 1.9, strokeLinecap: 'round' };
    switch (kind) {
        case 'grin':
            return <path d="M53.6 60.2Q60 68.6 66.4 60.2Z" fill="#fff" stroke="#8a2f24" strokeWidth="1.6" strokeLinejoin="round" />;
        case 'open':
            return (
                <g>
                    <path d="M54 60Q60 70.8 66 60Z" fill="#7a241c" />
                    <path d="M56.8 65.4q3.2 -2.4 6.4 0q-3.2 3.2 -6.4 0Z" fill="#f58a90" />
                    <path d="M55.4 60.3h9.2v1.5h-9.2Z" fill="#fff" />
                </g>
            );
        case 'o':
            return <ellipse cx="60" cy="63.4" rx="2.8" ry="3.5" fill="#7a241c" />;
        case 'yawn':
            return <g><ellipse cx="60" cy="63.8" rx="3.6" ry="4.7" fill="#7a241c" /><ellipse cx="60" cy="66" rx="2.2" ry="1.8" fill="#f58a90" /></g>;
        case 'frown':
            return <path d="M55.6 64.6Q60 60.4 64.4 64.6" {...line} />;
        case 'tiny':
            return <path d="M58 62.6q2 1.4 4 0" {...line} strokeWidth="1.7" />;
        case 'tongue':
            return (
                <g>
                    <path d="M54.4 60.4Q60 66.4 65.6 60.4" {...line} />
                    <path d="M59.6 63.4q3 5.6 5.4 -0.6Z" fill="#f58a90" stroke="#8a2f24" strokeWidth="1" strokeLinejoin="round" />
                </g>
            );
        default:
            return <path d="M55 60.8Q60 66.2 65 60.8" {...line} />;
    }
}

function Face({ face = 'happy' }) {
    const [eyes, mouth, brows] = FACES[face] || FACES.happy;
    const blush = face === 'shy' || face === 'love' ? 1 : 0.62;
    const brow = { fill: 'none', stroke: HAIR, strokeWidth: 1.6, strokeLinecap: 'round' };
    return (
        // Keyed by the mood: a new one blinks in (.g-eyes) instead of popping.
        <g key={face} className="g-face">
            <ellipse cx="42" cy="59" rx="6.4" ry="4.2" fill="url(#ncg-blush)" opacity={blush} />
            <ellipse cx="78" cy="59" rx="6.4" ry="4.2" fill="url(#ncg-blush)" opacity={blush} />
            <g className="g-eyes">
                <Eye kind={eyes} x={48.5} side="l" />
                <Eye kind={eyes} x={71.5} side="r" />
            </g>
            <g className="g-brows">
                {brows === 'sad' ? (
                    <><path d="M43.6 43.2q4.6 -2.8 8.4 -3.4" {...brow} /><path d="M76.4 43.2q-4.6 -2.8 -8.4 -3.4" {...brow} /></>
                ) : brows === 'angry' ? (
                    <><path d="M43.6 39.4q4.6 0.8 8.6 3.6" {...brow} strokeWidth="2" /><path d="M76.4 39.4q-4.6 0.8 -8.6 3.6" {...brow} strokeWidth="2" /></>
                ) : brows === 'raise' ? (
                    <><path d="M44 42.4q4.2 -1.6 8.2 -0.4" {...brow} /><path d="M67.4 39q4.2 -2.4 8.4 0.2" {...brow} /></>
                ) : brows === 'up' ? (
                    <><path d="M44 40q4.2 -2.4 8.2 -0.8" {...brow} /><path d="M67.8 39.2q4 -1.6 8.2 0.8" {...brow} /></>
                ) : (
                    <><path d="M44.2 42.2q4 -1.9 8 -0.7" {...brow} opacity=".85" /><path d="M67.8 41.5q4 -1.2 8 0.7" {...brow} opacity=".85" /></>
                )}
            </g>
            <path d="M58.6 56.4q1.4 1.3 2.8 0" fill="none" stroke="#c57f4e" strokeWidth="1.3" strokeLinecap="round" />
            <ellipse cx="59.2" cy="54.6" rx="1.3" ry=".9" fill="#fff" opacity=".5" />
            <Mouth kind={mouth} />
        </g>
    );
}

/** A four-point twinkle. */
const Spark = ({ x, y, s = 1, className = '', fill = '#fbd77c' }) => (
    <path className={`g-spark ${className}`} transform={`translate(${x} ${y}) scale(${s})`} d="M0 -4Q0.7 -0.7 4 0Q0.7 0.7 0 4Q-0.7 0.7 -4 0Q-0.7 -0.7 0 -4Z" fill={fill} />
);

function Arm({ side, sleeve, gown, girl = true }) {
    const x = side === 'l' ? 47.5 : 72.5;
    return (
        <g className={`g-arm g-arm-${side}`}>
            <g className="w">
                <rect x={x - 3.7} y="73" width="7.4" height="24" rx="3.7" fill={LIMB} />
                <circle cx={x} cy="97.4" r="4.3" fill={SKIN} />
                <path d={`M${x - 3.7} 90.2h7.4M${x - 3.7} 92.6h7.4`} stroke="#f2b632" strokeWidth="1.2" />
                <path d={`M${x - 3.7} 90.2h2.4M${x - 3.7} 92.6h2.4`} stroke="#fff3c0" strokeWidth="1.2" />
                {gown
                    ? <ellipse cx={x} cy="76" rx="5.8" ry="5.2" fill={sleeve} />
                    : <path d={`M${x - 4.7} 72.4a4.7 4.7 0 0 1 9.4 0v7.6h-9.4Z`} fill={sleeve} />}
                {/* What she can hold: the mirror she admires herself in, or
                    the coin she gives away. In her right hand when she is
                    standing, her left when the right has the chain ([data-pose]). */}
                {!!girl && (
                    <>
                        <g className="g-mirror">
                            <rect x={x - 1.1} y="99" width="2.2" height="9" rx="1" fill={GOLD} />
                            <ellipse cx={x} cy="114" rx="6.6" ry="7.6" fill={GOLD} />
                            <ellipse cx={x} cy="114" rx="4.9" ry="5.9" fill="url(#ncg-glass)" />
                            <path d={`M${x - 2.6} 112.4l3 -3.4`} stroke="#fff" strokeWidth="1.4" strokeLinecap="round" />
                        </g>
                        <g className="g-coin">
                            <circle cx={x} cy="106" r="8.2" fill="#b3730a" />
                            <circle cx={x} cy="105.2" r="8" fill={GOLD} />
                            <circle cx={x} cy="105.2" r="5.8" fill="none" stroke="#c98a12" strokeWidth=".9" />
                            <path d={`M${x - 3.2} 101.4q2.2 -1.8 4.6 -1.2`} fill="none" stroke="#fff" strokeWidth="1.3" strokeLinecap="round" opacity=".9" />
                            <text x={x} y="108.4" textAnchor="middle" fontSize="8.5" fontWeight="800" fill="#8a5606" fontFamily="system-ui, sans-serif">৳</text>
                        </g>
                    </>
                )}
            </g>
        </g>
    );
}

export function Girl({ pose = 'idle', face = 'happy', outfit = 'saree', className = '', style }) {
    const gown = outfit === 'gown';
    return (
        <svg viewBox="0 0 120 150" className={`nc-fig nc-girl ${className}`} data-pose={pose} data-outfit={outfit} style={style} aria-hidden="true" focusable="false">
            <Paint />
            <ellipse className="g-shadow" cx="60" cy="145.5" rx="27" ry="4.6" fill="url(#ncg-ground)" />
            <g className="g-root">
                <g className="w">
                    {/* The loose end of the saree, over her shoulder and down her back. */}
                    {!gown && (
                        <g className="g-pallu">
                            <path d="M45 73C36 84 31 102 27 124l11 3.4C40.6 106 45 90 51 79Z" fill="url(#ncg-saree)" />
                            <path d="M27 124l11 3.4 -1 4.2 -11 -3.4Z" fill="url(#ncg-navy)" />
                            <path d="M27.2 126.2l10.8 3.3" stroke="#fbd77c" strokeWidth=".9" />
                        </g>
                    )}
                    <path className="g-hairback" d="M31 46C28 18 92 18 89 46c3 16 1 32 -5 42H36C30 78 28 62 31 46Z" fill="url(#ncg-hair)" />

                    <g className="g-leg g-leg-l"><g className="w"><rect x="50" y="128" width="5.4" height="13" rx="2.6" fill={LIMB} /><ellipse cx="52" cy="142" rx="6.3" ry="3.6" fill={gown ? GOLD : 'url(#ncg-navy)'} /><ellipse cx="50.4" cy="140.8" rx="2.4" ry="1" fill="#fff" opacity=".35" /></g></g>
                    <g className="g-leg g-leg-r"><g className="w"><rect x="64.6" y="128" width="5.4" height="13" rx="2.6" fill={LIMB} /><ellipse cx="68" cy="142" rx="6.3" ry="3.6" fill={gown ? GOLD : 'url(#ncg-navy)'} /><ellipse cx="66.4" cy="140.8" rx="2.4" ry="1" fill="#fff" opacity=".35" /></g></g>

                    <g className="g-body">
                        <rect x="56" y="65" width="8" height="9" rx="3" fill={LIMB} />
                        <ellipse cx="60" cy="70.6" rx="6.5" ry="2.6" fill="#8f4f2a" opacity=".42" />
                        {gown ? (
                            <>
                                <path className="g-skirt" d="M48 86C40 98 25 122 22 135Q60 147 98 135C95 122 80 98 72 86Z" fill="url(#ncg-gown)" />
                                {/* Folds: where the cloth turns from the light, and where it catches it. */}
                                <path className="g-skirt" d="M63 88C66 104 72 126 76 140.4Q88 139 98 135C95 122 80 98 72 86Z" fill="#0a1424" opacity=".38" />
                                <path className="g-skirt" d="M50.5 90C46 104 38 124 34 138.2L41.5 140C44 124 49 104 54 90Z" fill="#8fb4f0" opacity=".3" />
                                <path className="g-skirt" d="M57 92C56 108 54 126 53 141M65 92C67 108 70 126 72 140.5" fill="none" stroke="#0a1424" strokeWidth="1" opacity=".3" />
                                <path className="g-skirt" d="M22 135Q60 147 98 135l.6 2.6Q60 150 21.4 137.6Z" fill="#0a1424" opacity=".45" />
                                <path d="M47.6 72.5Q60 77.5 72.4 72.5L73.2 88Q60 91.5 46.8 88Z" fill="url(#ncg-navy)" />
                                <path d="M46.5 84.5Q60 88.5 73.5 84.5V89.5Q60 93.5 46.5 89.5Z" fill="url(#ncg-orange)" />
                                <path d="M71 87l7.5 -3.6v8.4Zm0 0l6.4 6.6 -8.4 0.4Z" fill="url(#ncg-orange)" />
                                <Spark x={38} y={116} s={0.8} /><Spark x={80} y={108} s={0.6} className="g-spark-b" /><Spark x={62} y={128} s={0.7} className="g-spark-c" /><Spark x={88} y={128} s={0.5} />
                                <path d="M52.5 78q7.5 5 15 0" fill="none" stroke="#f2b632" strokeWidth="1.3" strokeLinecap="round" /><circle cx="60" cy="81.4" r="1.6" fill={GOLD} />
                            </>
                        ) : (
                            <>
                                <path className="g-skirt" d="M47 86C44 100 37 122 34 135Q60 144 86 135C83 122 76 100 73 86Z" fill="url(#ncg-saree)" />
                                <path className="g-skirt" d="M64 88C67 104 71 124 73 138.6Q80 137.4 86 135C83 122 76 100 73 86Z" fill="#8a3d02" opacity=".3" />
                                <path className="g-skirt" d="M34 135Q60 144 86 135l1.2 5.2Q60 149.5 32.8 140.2Z" fill="url(#ncg-navy)" />
                                <path className="g-skirt" d="M33.6 137.4Q60 146.4 86.4 137.4" fill="none" stroke="#fbd77c" strokeWidth="1" />
                                <path className="g-skirt" d="M56 92c-1 14 -3 30 -5 44M61 92c0 14 0 30 0 46M66 92c1 14 3 30 5 44" fill="none" stroke="#b85808" strokeWidth=".9" opacity=".7" />
                                <path d="M47 72.5Q60 68.5 73 72.5L74 88Q60 91 46 88Z" fill="url(#ncg-navy)" />
                                {/* The drape across her front, hip to shoulder. */}
                                <path d="M74 99C64 93 53 84 44.5 75l4.5 -4.5C56 78 66 85 75.5 89.5Z" fill="url(#ncg-saree)" />
                                <path d="M74.6 97.2C64.6 91.2 54 82.6 45.8 73.8" fill="none" stroke={NAVY} strokeWidth="1.6" />
                                <path d="M52.5 78q7.5 4.5 15 0" fill="none" stroke="#f2b632" strokeWidth="1.3" strokeLinecap="round" />
                            </>
                        )}
                    </g>

                    <g className="g-head">
                        <g className="w">
                            <circle cx="33.6" cy="52" r="4.3" fill={SKIN} /><circle cx="86.4" cy="52" r="4.3" fill="#d99866" />
                            <g className="g-earring"><circle cx="33.2" cy="57.2" r="1.6" fill={GOLD} /><path d="M29.8 62.6q3.4 -5.2 6.8 0Z" fill={GOLD} /><circle cx="31" cy="63.8" r=".9" fill="#fbd77c" /><circle cx="33.2" cy="64.4" r=".9" fill="#fbd77c" /><circle cx="35.4" cy="63.8" r=".9" fill="#fbd77c" /></g>
                            <g className="g-earring g-earring-r"><circle cx="86.8" cy="57.2" r="1.6" fill={GOLD} /><path d="M83.4 62.6q3.4 -5.2 6.8 0Z" fill={GOLD} /><circle cx="84.6" cy="63.8" r=".9" fill="#fbd77c" /><circle cx="86.8" cy="64.4" r=".9" fill="#fbd77c" /><circle cx="89" cy="63.8" r=".9" fill="#fbd77c" /></g>
                            <ellipse cx="60" cy="48" rx="26.5" ry="24.5" fill={SKIN} />
                            <Face face={face} />
                            {/* Fringe, swept to one side, with the light on it. */}
                            <path d="M33.2 46C31 24 52 17 62 19.5 78 17 91 28 87.5 47 84.5 38.5 77 33 67.5 32 61 39 46.5 43.5 33.2 46Z" fill="url(#ncg-hair)" />
                            <path d="M39.5 31.5q9.5 -8.5 23 -7.2" fill="none" stroke="#fff" strokeWidth="2.6" strokeLinecap="round" opacity=".26" />
                            <path d="M44 35q8 -5.5 17 -5.8" fill="none" stroke="#fff" strokeWidth="1.2" strokeLinecap="round" opacity=".2" />
                            <circle cx="60" cy="41.2" r="1.5" fill="#cf2e2e" /><circle cx="59.6" cy="40.8" r=".5" fill="#fff" opacity=".7" />
                            {gown ? (
                                <g className="g-tiara">
                                    <path d="M45 23l4.5 -8 5 6.5L60 10.5l5.5 11 5 -6.5 4.5 8Q60 27 45 23Z" fill={GOLD} stroke="#b3730a" strokeWidth=".7" strokeLinejoin="round" />
                                    <circle cx="60" cy="17" r="1.8" fill="#e8425a" /><circle cx="59.5" cy="16.5" r=".6" fill="#fff" /><circle cx="50.5" cy="20.5" r="1" fill="#fff" /><circle cx="69.5" cy="20.5" r="1" fill="#fff" />
                                </g>
                            ) : (
                                <g className="g-hat">
                                    <ellipse cx="60" cy="26.5" rx="41" ry="9.2" fill="url(#ncg-hat)" stroke="#c9a05a" strokeWidth=".8" />
                                    <path d="M39.5 26C38 6 82 6 80.5 26Q60 31.5 39.5 26Z" fill="url(#ncg-hat)" stroke="#c9a05a" strokeWidth=".8" />
                                    <path d="M39.4 21.5Q60 27.5 80.6 21.5L80.5 26Q60 31.5 39.5 26Z" fill="url(#ncg-orange)" />
                                    <path d="M46 12q8 -4.5 17 -3.6" fill="none" stroke="#fff" strokeWidth="2" strokeLinecap="round" opacity=".6" />
                                    <circle cx="74.5" cy="24" r="3.3" fill="#fff" /><circle cx="74.5" cy="24" r="1.5" fill={GOLD} />
                                </g>
                            )}
                        </g>
                    </g>

                    {/* After the head: a raised hand shows beside her face, not behind it. */}
                    <Arm side="l" sleeve={gown ? '#3d63a3' : 'url(#ncg-navy)'} gown={gown} />
                    <Arm side="r" sleeve={gown ? '#1f3a66' : 'url(#ncg-navy)'} gown={gown} />
                </g>
            </g>
        </svg>
    );
}

/** The boy who runs the piece to the cart. `face` as the girl's. */
export function Boy({ pose = 'idle', face = 'happy', className = '', style }) {
    const leg = (side, x) => (
        <g className={`g-leg g-leg-${side}`}>
            <g className="w">
                <rect x={x - 3.8} y="108" width="7.6" height="26" rx="3.8" fill={LIMB} />
                <rect x={x - 4.8} y="104" width="9.6" height="12" rx="3" fill="url(#ncg-navy)" />
                <ellipse cx={x} cy="137.5" rx="7" ry="4.2" fill="url(#ncg-orange)" />
                <path d={`M${x - 5.5} 139.4h11`} stroke="#fff" strokeWidth="1.3" />
            </g>
        </g>
    );
    const arm = (side, x) => (
        <g className={`g-arm g-arm-${side}`}>
            <g className="w">
                <rect x={x - 3.6} y="73" width="7.2" height="24" rx="3.6" fill={LIMB} />
                <path d={`M${x - 4.6} 72.4a4.6 4.6 0 0 1 9.2 0v11h-9.2Z`} fill="url(#ncg-navy)" />
                <circle cx={x} cy="97.4" r="4.2" fill={SKIN} />
            </g>
        </g>
    );
    return (
        <svg viewBox="0 0 120 150" className={`nc-fig nc-boy ${className}`} data-pose={pose} style={style} aria-hidden="true" focusable="false">
            <Paint />
            <ellipse className="g-shadow" cx="60" cy="145.5" rx="25" ry="4.4" fill="url(#ncg-ground)" />
            <g className="g-root">
                <g className="w">
                    {/* The backpack, seen past his shoulder. */}
                    <g className="g-pack">
                        <rect x="66" y="70" width="26" height="33" rx="8" fill="url(#ncg-orange)" />
                        <rect x="70.5" y="84" width="17" height="12" rx="3.5" fill="#ffc35c" />
                        <path d="M67 77.5h24" stroke="#b85808" strokeWidth="1.4" />
                    </g>
                    {leg('l', 54)}
                    {leg('r', 66)}
                    <g className="g-body">
                        <rect x="56" y="65" width="8" height="9" rx="3" fill={LIMB} />
                        <ellipse cx="60" cy="70.6" rx="6.5" ry="2.6" fill="#8f4f2a" opacity=".42" />
                        <path d="M46 76a7 7 0 0 1 7 -7h14a7 7 0 0 1 7 7v28a5 5 0 0 1 -5 5H51a5 5 0 0 1 -5 -5Z" fill="url(#ncg-navy)" />
                        <path d="M52.5 69.5v39M67.5 69.5v39" stroke="#f38b18" strokeWidth="2.6" strokeLinecap="round" />
                        <path d="M55 96h10" stroke="#fbd77c" strokeWidth="1.4" strokeLinecap="round" />
                    </g>
                    <g className="g-head">
                        <g className="w">
                            <circle cx="33.6" cy="52" r="4.3" fill={SKIN} /><circle cx="86.4" cy="52" r="4.3" fill="#d99866" />
                            <ellipse cx="60" cy="48" rx="26.5" ry="24.5" fill={SKIN} />
                            <Face face={face} />
                            <path d="M33.4 44C31 22 89 22 86.6 44 80 36 70 33.5 60 33.5S40 36 33.4 44Z" fill="url(#ncg-hair)" />
                            {/* Cap, peak to one side. */}
                            <path d="M35 34C35 10 85 10 85 34Q60 27 35 34Z" fill="url(#ncg-orange)" />
                            <path d="M35 34Q22 33 14.5 39.5 27 42 40 37.5Z" fill="#c05d07" />
                            <path d="M40 31.5Q60 25 80 31.5" fill="none" stroke="#fbd77c" strokeWidth="1.4" />
                            <path d="M44 17q8 -5 17 -4.4" fill="none" stroke="#fff" strokeWidth="2.2" strokeLinecap="round" opacity=".45" />
                            <circle cx="60" cy="13.5" r="2.2" fill="#fbd77c" />
                        </g>
                    </g>
                    {arm('l', 47.5)}
                    {arm('r', 72.5)}
                </g>
            </g>
        </svg>
    );
}
