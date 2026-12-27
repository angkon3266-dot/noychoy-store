/**
 * The shop's name as it is written on the logo line: "NoyChoy" with a smaller
 * ".com", in the serif it had before the 27 Dec 2026 restyle (owner: "Mention
 * noychoy.com rather than just noychoy also with previous font. .com should be
 * smaller in size"). A store name without a domain ending shows as it is.
 */
export default function Wordmark({ name, className = '' }) {
    const [, base, tld = ''] = /^(.*?)(\.[a-z]{2,6}(?:\.[a-z]{2})?)?$/i.exec(name || '') || [null, name || ''];

    return <span className={`wordmark ${className}`}>{base}{tld && <span className="wordmark-tld">{tld}</span>}</span>;
}
