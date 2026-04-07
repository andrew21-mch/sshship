import express from "express";

const app = express();
app.use(express.json({ limit: "256kb" }));

function sharedSecret() {
  return process.env.OPENCLAW_SHARED_SECRET || "";
}

function unauthorized(res) {
  return res.status(401).json({ error: "unauthorized" });
}

app.get("/health", (_req, res) => {
  res.status(200).send("OK");
});

app.post("/webhooks/sshship", (req, res) => {
  const auth = req.header("authorization") || "";
  const expected = sharedSecret();
  if (!expected) {
    return res.status(500).json({ error: "OPENCLAW_SHARED_SECRET not configured" });
  }
  if (!auth.startsWith("Bearer ") || auth.slice("Bearer ".length) !== expected) {
    return unauthorized(res);
  }

  const type = req.body?.type;
  const payload = req.body?.payload;

  // Minimal receiver: log and ack.
  console.log(
    JSON.stringify(
      {
        at: new Date().toISOString(),
        type,
        payload,
      },
      null,
      2
    )
  );

  res.status(200).json({ ok: true });
});

const port = Number(process.env.PORT || 3000);
app.listen(port, "0.0.0.0", () => {
  console.log(`receiver listening on ${port}`);
});

