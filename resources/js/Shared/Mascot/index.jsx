// The shop's animated characters, as one chunk that loads after the page has
// painted: the girl on the edge of the shop (Stage), the delivery boy who runs
// a piece to the cart (Runner), the bag that pours at checkout (Pour) and the
// thank-you party (Party). Admin → Appearance → "Animated characters" switches
// each of them off.
export { default as Stage } from './Stage';
export { default as Runner } from './Runner';
export { Party, Pour } from './Celebrate';
