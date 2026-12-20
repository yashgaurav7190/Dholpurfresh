<!DOCTYPE html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex" />
    <title>{{ config('app.name') }} API</title>
    <link rel="icon" type="image/png" href="/favicon.png" />
    <link rel="stylesheet" href="/swagger-ui/swagger-ui.css" />
    <style>
      body { margin: 0; }
      .swagger-ui .info { margin: 30px 0; }
    </style>
  </head>
  <body>
    <div id="swagger-ui"></div>
    <script src="/swagger-ui/swagger-ui-bundle.js"></script>
    <script>
      // A successful sign-in from this page fills in the token.
      const ui = SwaggerUIBundle({
        url: "/docs/api.json",
        dom_id: "#swagger-ui",
        deepLinking: true,
        docExpansion: "none",
        filter: true,
        displayRequestDuration: true,
        defaultModelsExpandDepth: -1,
        responseInterceptor(response) {
          if (response.ok && /\/api\/auth\//.test(response.url)) {
            try {
              const { token } = JSON.parse(response.text);
              if (token) ui.preauthorizeApiKey("bearer", token);
            } catch { /* not JSON */ }
          }
          return response;
        },
      });
    </script>
  </body>
</html>
