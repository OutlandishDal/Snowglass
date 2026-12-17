// Snowglass branding for one owner's TVs. Open tv.html?c=bwsc to use it.
window.SG_CUSTOMER = {
  name: 'BigWhiteSkiCondo.com',
  logo: 'logo.png',                                          // in this folder; light artwork on a transparent background
  link: 'https://bigwhiteskicondo.com/availability-calendar/', // the logo opens this (booking page)
  linkLabel: 'Book your winter holiday',
  qr: 'qr.png',                                              // optional QR code of the link, shown on TVs so guests can book on their phone
  qrLabel: 'Book your stay',
  hill: 'bigwhite',                                          // hill shown at start
  hills: ['bigwhite', 'whistler', 'sunpeaks'],               // hills the arrows step through
  camsOnly: true,                                            // only mountains with live webcams (skips hills without cams)
  welcome: false,                                            // welcome screen is off (owner choice); 'Welcome to' shows it only with ?welcome=1
  welcomeSeconds: 10,
  hillLogos: { bigwhite: 'bigwhite-logo.png', sunpeaks: 'sunpeaks-logo.png', whistler: 'whistler-logo.png' },           // optional logo shown instead of a hill's name (file in this folder)
  adEvery: 3,                                                // show the logo + QR card every 3rd panel change (0 = always on screen)
  camEvery: 8,                                               // seconds per webcam
  maps: { bigwhite: [                                          // full-screen maps per hill (files in this folder), one per showing, in turn
    { file: 'bigwhite-map.jpg', label: 'Trail map' },
    { file: 'bigwhite-village-map.jpg', label: 'Village map' },
    { file: 'bigwhite-nordic-map.jpg', label: 'Nordic & wilderness trails' } ] },
  mapEvery: 180,                                             // seconds between trail map showings
  mapSeconds: 20,                                            // seconds the map stays up
  mapLogos: 'owner',                                         // logos on the map: 'owner' or 'both' (adds Snowglass)
  look: 'frame',                                             // how the webcam is shown: 'frame' (picture frame) or 'globe' (snow globe)
  tour: false,                                               // true = change hill every 30 s on its own
  events: true,                                              // resort events card (takes turns with the conditions tiles)
  eventCount: 2,                                             // events at a time: 2 or 4
  eventScroll: false,                                        // true = scroll slowly through all upcoming events
  alerts: true                                               // resort alert bar (lift closures etc.)
};
