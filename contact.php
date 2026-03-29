<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Contact | E-Habal-Habal</title>
  <style>
    body { font-family: Arial, sans-serif; background: #f4f6fa; color: #222; margin: 0; }
    .container { max-width: 600px; margin: 40px auto; background: #fff; border-radius: 12px; box-shadow: 0 4px 24px rgba(0,0,0,0.08); padding: 32px 28px; }
    h1 { color: #0d6efd; font-size: 2rem; margin-bottom: 18px; }
    p { font-size: 1.1rem; margin-bottom: 16px; }
    .contact-info { margin-bottom: 18px; }
    .contact-label { font-weight: bold; color: #0d6efd; }
    .contact-value { margin-left: 8px; }
    .logo { width: 60px; margin-bottom: 18px; }
    form { margin-top: 18px; }
    input, textarea { width: 100%; padding: 8px; margin-bottom: 12px; border-radius: 6px; border: 1px solid #cfd8dc; font-size: 1rem; }
    button { background: #0d6efd; color: #fff; border: none; border-radius: 6px; padding: 10px 18px; font-size: 1rem; cursor: pointer; }
    button:hover { background: #0b5ed7; }
  </style>
</head>
<body>
  <div class="container">
    <img src="motor_logo.png" alt="E-Habal-Habal Logo" class="logo">
    <h1>Contact Us</h1>
    <div class="contact-info">
      <div><span class="contact-label">Customer Support:</span><span class="contact-value">+63 912 345 6789</span></div>
      <div><span class="contact-label">Email:</span><span class="contact-value">support@e-habal.com</span></div>
      <div><span class="contact-label">Office Address:</span><span class="contact-value">Pili, Linaban, Guintas, Philippines</span></div>
    </div>
    <p>For any questions, feedback, or concerns, please fill out the form below and our team will get back to you as soon as possible.</p>
    <form id="contactForm">
      <input type="text" name="name" id="contactName" placeholder="Your Name" required>
      <input type="email" name="email" id="contactEmail" placeholder="Your Email" required>
      <textarea name="message" id="contactMessage" rows="4" placeholder="Your Message" required></textarea>
      <button type="submit">Send Message</button>
    </form>
    <div id="contactStatus" style="margin-top:12px;color:#0d6efd;font-weight:600;"></div>
    <p style="text-align:center;margin-top:32px;">
      <a href="passenger_dashboard.php" style="display:inline-block;background:#0d6efd;color:#fff;padding:10px 24px;border-radius:8px;text-decoration:none;font-size:1.1rem;font-weight:600;box-shadow:0 2px 8px rgba(13,110,253,0.08);transition:background 0.2s;">Back to Dashboard</a>
    </p>
    <script>
      document.getElementById('contactForm').onsubmit = async function(e) {
        e.preventDefault();
        const name = document.getElementById('contactName').value.trim();
        const email = document.getElementById('contactEmail').value.trim();
        const message = document.getElementById('contactMessage').value.trim();
        document.getElementById('contactStatus').textContent = '';
        if (!name || !email || !message) {
          document.getElementById('contactStatus').textContent = 'Please fill out all fields.';
          return;
        }
        const res = await fetch('api/send_contact.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ name, email, message })
        });
        const data = await res.json();
        if (data.success) {
          document.getElementById('contactStatus').textContent = 'Message sent successfully!';
          document.getElementById('contactForm').reset();
        } else {
          document.getElementById('contactStatus').textContent = data.message || 'Failed to send message.';
        }
      };
    </script>
  </div>
</body>
</html>
