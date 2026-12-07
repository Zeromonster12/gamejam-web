<?php

namespace Tests\Unit;

use App\Support\ClientIp;
use App\Support\Csv;
use App\Support\FormToken;
use App\Support\LoginGate;
use Tests\TestCase;

class SupportTest extends TestCase
{
    public function test_normalizacia_ip(): void
    {
        $this->assertSame('203.0.113.5', ClientIp::normalize('203.0.113.5'));
        $this->assertSame('203.0.113.5', ClientIp::normalize('::ffff:203.0.113.5'));
        $this->assertSame('2001:db8:1:2::/64', ClientIp::normalize('2001:db8:1:2:aaaa:bbbb:cccc:dddd'));
        $this->assertSame('2001:db8:1:2::/64', ClientIp::normalize('2001:0db8:0001:0002::1'));
        $this->assertSame('2001:db8:0:0::/64', ClientIp::normalize('2001:db8::1'));
        foreach ([null, '', 'abc', '999.1.1.1', '1.2.3.4:80', str_repeat('1', 101)] as $bad) {
            $this->assertNull(ClientIp::normalize($bad), (string) $bad);
        }
    }

    public function test_ip_hash_je_hmac_base64url_ako_vo_webe(): void
    {
        $expected = rtrim(strtr(base64_encode(hash_hmac('sha256', '203.0.113.5', 'test-ip-hash-secret-0123456789', true)), '+/', '-_'), '=');
        $this->assertSame($expected, ClientIp::hash('203.0.113.5'));
        config(['gamejam.ip_hash_secret' => 'kratky']);
        $this->expectException(\RuntimeException::class);
        ClientIp::hash('x');
    }

    public function test_token_formulara(): void
    {
        $now = 1_800_000_000_000;
        $t = FormToken::issue($now);
        $this->assertSame('too-fast', FormToken::check($t, $now + 2_999));
        $this->assertSame('ok', FormToken::check($t, $now + 3_000));
        $this->assertSame('ok', FormToken::check($t, $now + 24 * 3600 * 1000));
        $this->assertSame('expired', FormToken::check($t, $now + 24 * 3600 * 1000 + 1));
        $this->assertSame('invalid', FormToken::check($t, $now - 5_001));
        $this->assertSame('invalid', FormToken::check(str_replace('v1.1', 'v1.2', $t), $now + 10_000));
        $this->assertSame('invalid', FormToken::check(substr($t, 0, -1).'A', $now + 10_000));
        $this->assertSame('invalid', FormToken::check(['x'], $now));
        $this->assertSame('invalid', FormToken::check(str_repeat('a', 201), $now));
    }

    public function test_csv_bunky(): void
    {
        $this->assertSame("'=1+1", Csv::cell('=1+1'));
        $this->assertSame("' =1+1", Csv::cell(' =1+1'));
        $this->assertSame("\"X,'=1+1,Y\"", Csv::cell('X,=1+1,Y'));
        $this->assertSame("\"a;'@SUM(A1)\"", Csv::cell('a;@SUM(A1)'));
        $this->assertSame('A =1+1 B', Csv::cell("A\t=1+1\tB"));
        $this->assertSame("\"riadok\n'=1+1\"", Csv::cell("riadok\n=1+1"));
        $this->assertSame('"orechy, \'-laktóza"', Csv::cell('orechy, -laktóza'));
        $this->assertSame('"say ""hi"""', Csv::cell('say "hi"'));
        $this->assertSame('"x,""\'=1+1,"', Csv::cell('x,"=1+1,'));
        $this->assertSame('"x, ""\'=1+1"', Csv::cell('x, "=1+1'));
        $this->assertSame('"a;""""\'=1"', Csv::cell('a;""=1'));
        $this->assertSame('"\'""=1+1"', Csv::cell('"=1+1'));
        $this->assertSame('"\' ""@SUM(A1)"', Csv::cell(' "@SUM(A1)'));
        $this->assertSame('"Peter ""Pete"" Novák"', Csv::cell('Peter "Pete" Novák'));
        $this->assertSame('"Programovanie, Grafika / art"', Csv::cell(['Programovanie', 'Grafika / art']));
        $this->assertSame('', Csv::cell(null));
        $this->assertSame('21', Csv::cell(21));
        $this->assertSame("\u{FEFF}a;b\r\n1;2\r\n", Csv::build(['a', 'b'], [[1, 2]]));
    }

    public function test_zdielane_rozsahy_ip(): void
    {
        config(['gamejam.shared_client_ranges' => []]);
        $this->assertTrue(ClientIp::isDistinct('203.0.113.5'));
        $this->assertFalse(ClientIp::isDistinct(null));
        config(['gamejam.shared_client_ranges' => ['10.0.0.0/8', '2001:db8:1::/48']]);
        $this->assertFalse(ClientIp::isDistinct('10.1.2.3'));
        $this->assertTrue(ClientIp::isDistinct('203.0.113.5'));
        $this->assertFalse(ClientIp::isDistinct(ClientIp::normalize('2001:db8:1:2::5')));
        $this->assertTrue(ClientIp::isDistinct(ClientIp::normalize('2001:db8:2:2::5')));
    }

    public function test_brzda_prihlasovania(): void
    {
        $this->assertSame(['locked' => false, 'delay' => 0.0], LoginGate::decide(4, 0, true));
        $this->assertTrue(LoginGate::decide(5, 0, true)['locked']);
        $this->assertSame(['locked' => false, 'delay' => 1.0], LoginGate::decide(5, 0, false));
        $this->assertSame(8.0, LoginGate::decide(8, 0, false)['delay']);
        $this->assertSame(30.0, LoginGate::decide(50, 0, false)['delay']);
        $this->assertSame(2.0, LoginGate::decide(0, 50, true)['delay']);
        $this->assertSame(30.0, LoginGate::decide(0, 200, true)['delay']);
    }
}
