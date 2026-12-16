<?php
// Public home page (signed out): what Snowglass is, how to put it on a TV, and sign-up / sign-in.
// Included by index.php; bootstrap is already loaded.
page_head('Live snow reports for your rental\'s TV');
?>
<section class="card hero">
  <img class="hero-logo" src="assets/logo.png" alt="Snowglass TV">
  <h1>Live snow reports on your rental's TV</h1>
  <p>Snowglass turns any Android TV, Google TV or Fire TV into a live ski-hill screen: big webcams, new snow, lifts,
    resort events and the forecast, with <b>your</b> logo and a QR code guests scan to book their next stay.
    It shows itself when the TV turns on and gets out of the way when guests press Home.</p>
  <p class="actions"><a class="btn" href="signup.php">Create your free account</a> <a class="btn ghost" href="login.php">Sign in</a>
    <a class="btn ghost" href="https://tv.snowglasstv.com/" target="_blank" rel="noopener">See it live</a></p>
</section>

<section class="card">
  <h2>Set it up in 5 minutes</h2>
  <ol class="steps">
    <li><b>Install the app on the TV.</b> From the TV's app store, install the free <b>Downloader</b> app (by AFTVnews).
      Open it, type <code>snowglasstv.com/tv</code> and press Go. If the TV asks, allow Downloader to install apps, then choose <i>Install</i>.</li>
    <li><b>Open Snowglass.</b> It starts showing snow reports straight away.</li>
    <li><b>Create your account</b> here and give your rental a name.</li>
    <li><b>Add the TV.</b> On the TV, hold OK on the remote for 3 seconds and choose <i>Owner: manage this TV</i>.
      Type the code it shows under <i>Add TV</i> on your page here.</li>
    <li><b>Make it yours:</b> upload your logo, add your booking link (the QR code is made for you), pick your hills and layout.
      Changes reach the TV within 10 minutes.</li>
  </ol>
  <p class="muted small">Works on Android TV, Google TV and Fire TV sticks with Fire OS. Fire TVs running Vega OS can't install outside apps.</p>
</section>

<section class="card">
  <h2>Made for rentals</h2>
  <ul class="steps">
    <li>Guests can pause it until checkout from the remote, and it comes back on its own after they leave (link your Airbnb or VRBO calendar).</li>
    <li>Reset any TV from your phone.</li>
    <li>Several TVs or several rentals, each with its own look.</li>
  </ul>
</section>
<?php page_foot();
