#!/usr/bin/env php
<?php
/**
 * Password Hash Generator
 * Use this script to generate a secure password hash for the admin config
 * 
 * Usage: php generate_password.php
 * Or:    php generate_password.php "your-password"
 */

echo "\n";
echo "╔══════════════════════════════════════════════════════════╗\n";
echo "║     Autozentrum Kiener - Admin Password Generator        ║\n";
echo "╚══════════════════════════════════════════════════════════╝\n\n";

// Get password from argument or prompt
if (isset($argv[1])) {
    $password = $argv[1];
} else {
    echo "Geben Sie das gewünschte Admin-Passwort ein: ";
    $password = trim(fgets(STDIN));
}

if (strlen($password) < 8) {
    echo "\n⚠️  FEHLER: Das Passwort muss mindestens 8 Zeichen lang sein.\n\n";
    exit(1);
}

// Generate hash
$hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

echo "\n✅ Passwort-Hash wurde generiert!\n\n";
echo "╔══════════════════════════════════════════════════════════╗\n";
echo "║ Kopieren Sie den folgenden Hash in die config/admin.json ║\n";
echo "╚══════════════════════════════════════════════════════════╝\n\n";

echo "\"password_hash\": \"$hash\"\n\n";

echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "⚠️  WICHTIG: Löschen Sie dieses Script nach der Verwendung!\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

// Password strength analysis
echo "📊 Passwort-Analyse:\n";
echo "   Länge: " . strlen($password) . " Zeichen\n";

$strength = 0;
$suggestions = [];

if (strlen($password) >= 12) {
    $strength++;
    echo "   ✓ Gute Länge (12+)\n";
} else {
    $suggestions[] = "Mindestens 12 Zeichen verwenden";
}

if (preg_match('/[a-z]/', $password) && preg_match('/[A-Z]/', $password)) {
    $strength++;
    echo "   ✓ Groß- und Kleinbuchstaben\n";
} else {
    $suggestions[] = "Groß- und Kleinbuchstaben verwenden";
}

if (preg_match('/\d/', $password)) {
    $strength++;
    echo "   ✓ Enthält Zahlen\n";
} else {
    $suggestions[] = "Zahlen hinzufügen";
}

if (preg_match('/[^a-zA-Z0-9]/', $password)) {
    $strength++;
    echo "   ✓ Enthält Sonderzeichen\n";
} else {
    $suggestions[] = "Sonderzeichen hinzufügen (!@#$%^&*)";
}

echo "\n   Stärke: ";
if ($strength <= 1) {
    echo "🔴 Schwach";
} elseif ($strength == 2) {
    echo "🟡 Mittel";
} elseif ($strength == 3) {
    echo "🟢 Gut";
} else {
    echo "🟢 Sehr gut";
}
echo "\n";

if (!empty($suggestions)) {
    echo "\n💡 Verbesserungsvorschläge:\n";
    foreach ($suggestions as $s) {
        echo "   - $s\n";
    }
}

echo "\n";
