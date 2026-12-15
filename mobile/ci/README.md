# Workflows do app (GitHub Actions)

`app-android.yml` e `app-ios-testflight.yml` vão para `.github/workflows/` no repositório. Ficam aqui até a conta do
GitHub usada no envio ter a permissão `workflow` (sem ela o GitHub recusa arquivos em `.github/workflows`).

Para mover depois de dar a permissão:

    git mv mobile/ci/app-android.yml mobile/ci/app-ios-testflight.yml .github/workflows/
