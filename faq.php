<?php
$pageTitle = 'FAQ';
$pageSubtitle = 'Answers about booking, posting rooms, your account, and staying safe.';
$activeNav = 'faq';

$dormTips = require __DIR__ . '/includes/tips-data.php';

$faqGroups = [
    'Booking' => [
        [
            'q' => 'How do I book a room?',
            'a' => 'Open any approved room from the Rooms page, pick your move-in date and number of beds, then click "Book this room" to finish the three-step booking modal. Bookings are open-ended: you pay the owner directly each month and simply tell the owner when you move out. You will need to sign in before confirming.',
        ],
        [
            'q' => 'How is bed availability calculated?',
            'a' => 'When you select a move-in date on a room page, the system counts beds held by approved bookings that are still open from that date and subtracts them from the room capacity. You can only reserve up to the number of free beds remaining.',
        ],
        [
            'q' => 'Can I cancel a booking if my plans change?',
            'a' => 'Yes. Sign in, open My bookings from the account menu, and click Cancel on any upcoming pending or approved reservation before its move-in date. After you move in, just tell the owner you are leaving and they will end the stay on the site.',
        ],
    ],
    'Posting a room' => [
        [
            'q' => 'How do I post a room listing?',
            'a' => 'Sign in and choose Create a room from the account menu or the home page. Fill in the title, description, monthly price, capacity, address, map pin, amenities, nearby places, and photos, then submit it for review.',
        ],
        [
            'q' => 'Why does my new or edited listing say Pending?',
            'a' => 'Every new listing waits for admin approval before guests can see it. If you edit an approved listing\'s title, description, price, capacity, address, map coordinates, or photos, it goes back to pending so an admin can review the update.',
        ],
        [
            'q' => 'What happens if my listing is declined?',
            'a' => 'You can view the admin\'s decline reason in My listings and when editing the room. Update your listing to address the feedback and save to resubmit it for another review.',
        ],
    ],
    'Account' => [
        [
            'q' => 'Do I need an account to browse rooms?',
            'a' => 'No. Anyone can browse approved listings, inspect amenities and nearby places, and view room map locations without signing in. An account is only required when you book a bed or post a room.',
        ],
        [
            'q' => 'How do I register and manage my profile?',
            'a' => 'Open Login and select Create an account to complete the three-step registration form with your email, password, full name, and phone number. Once signed in, you can view your details in My Profile.',
        ],
        [
            'q' => 'Where can I find my bookings and my listings?',
            'a' => 'Open the account menu in the top-right corner of the navigation bar. Use My bookings to track reservations you made, and My Listings to manage rooms you posted.',
        ],
    ],
    'Safety' => [
        [
            'q' => 'Why does an admin review every room?',
            'a' => 'Admin review helps ensure listings include clear details, valid pricing, real photos, and accurate location information before they appear in Browse rooms. Unapproved or declined rooms remain hidden from guests.',
        ],
        [
            'q' => 'How can I check where a room is located before booking?',
            'a' => 'Approved rooms with pinned coordinates show a read-only map and an "Open in OpenStreetMap" link in the Location section. Use the map and nearby places list to check the surrounding streets before reserving.',
        ],
        [
            'q' => 'Can I book my own listing?',
            'a' => 'No. Owners cannot create bookings for their own rooms so bed counts stay accurate for guests.',
        ],
    ],
];

require_once __DIR__ . '/includes/header.php';
?>

    <!-- ===================== FAQ ===================== -->
    <section class="section">
      <div class="container container-narrow">
        <div class="faq-groups">
          <?php foreach ($faqGroups as $groupName => $items): ?>
            <div class="faq-group">
              <h2><?= h($groupName) ?></h2>
              <div class="faq-list">
                <?php foreach ($items as $item): ?>
                  <details class="card faq-item">
                    <summary><?= h($item['q']) ?></summary>
                    <p><?= h($item['a']) ?></p>
                  </details>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- ===================== DORM LIFE TIPS ===================== -->
    <section class="section section-alt">
      <div class="container">
        <h2 class="section-title">Dorm life <span class="text-accent">tips</span></h2>
        <p class="section-subtitle">Practical reminders before you choose and move into a room.</p>
        <div class="tips-grid">
          <?php foreach ($dormTips as $tip): ?>
            <article class="card tip-card">
              <h3><?= h((string)($tip['title'] ?? '')) ?></h3>
              <p><?= h((string)($tip['body'] ?? '')) ?></p>
            </article>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
