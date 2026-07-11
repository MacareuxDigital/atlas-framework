# Macareux Atlas Framework

[English](README.md) | **日本語**

**セキュアで権限を意識した AI アシスタント**を構築するための CMS アダプターアーキテクチャです。

CMS は本人確認・認可・コンテンツのソース・オブ・トゥルースであり続けます。AI エージェント（Assistant Core）は意図理解・再ランキング・回答生成を担います。アダプターは小さく安定した HTTP 契約で両者をつなぐため、エージェント実装を変えずに Concrete CMS、WordPress、ヘッドレス CMS、Salesforce、kintone などへ接続できます。

Atlas は CMS 既存の検索を再利用します。始めるために、別途 RAG パイプラインやベクトルストア、コンテンツの複製は不要です。

> 知識は CMS に属する。理解は AI に属する。信頼は、その境界に属する。

詳細な仕様・ガイド類（`docs/` など）は英語のみです。この README のみ日本語版があります。

## なぜ Atlas か

| | Macareux Atlas | 独自 RAG / ベクトル DB | CMS ネイティブ AI チャットボット | LLM + CMS API 直結 |
|---|---|---|---|---|
| **回答時点で CMS 権限を尊重** | はい — アダプターがセッション単位で強制 | 弱いことが多い — 埋め込みは一度きり索引化されがちで ACL 同期が難しい | まちまち；公開のみ／管理者のみになりがち | 誤りやすい；呼び出し側が認可を再実装 |
| **エージェントを CMS / サービス横断で再利用** | はい — 同じ Core、アダプターを差し替え | いいえ — ソースごとに索引とパイプラインが必要 | いいえ — 特定 CMS に固定 | いいえ — システムごとに個別実装 |
| **検索モデル** | 既存の CMS キーワード検索 + 二段階ハイドレート | 埋め込み、チャンク、ベクトルストア、再索引ジョブ | ベンダー固有 | アドホックなクエリ |
| **立ち上げの運用 / コスト** | アダプター + 共有シークレット；既にある CMS 検索を利用 | 高い — 取り込み、埋め込み、保存、更新、ドリフト監視 | プラグイン導入；制御は限定的 | 中〜高のエンジニアリング |
| **コンテンツ所有 / セキュリティ境界** | 明確 — アダプターが返した内容だけが回答に使える | 分断 — コンテンツのコピーがベクトルストアに存在 | 単一 CMS 製品の内部 | 設計しない限り曖昧 |
| **アダプター / 連携の工数** | 小さい、契約駆動（エンドポイント 3 つ） | 知識ソースごとに大きい | 該当なし（フレームワークではない） | 大きい、一回限り |

Atlas は、すでに CMS の検索と権限を信頼しており、知識を別 RAG ストアへ複製せずに AI を載せたいチーム向けです。

## このリポジトリに含まれるもの

| 含まれる | 含まれない |
|----------|------------|
| フレームワーク仕様 | Assistant Core（AI オーケストレーション） |
| OpenAPI 契約 | ブラウザ用チャットウィジェット |
| CMS アダプター（Concrete CMS リファレンス） | LLM プロバイダー連携 |

Assistant Core とチャット UI は別プロジェクト（多くの場合プライベート）です。このリポジトリは、それらがアダプター経由で CMS と話すための契約を定義します。

## アーキテクチャ

```mermaid
flowchart TB
  browser[Browser / chat UI]
  adapter[CMS Adapter]
  core[Assistant Core]
  llm[LLM provider]
  cms[CMS search and permissions]

  browser -->|"session/start"| adapter
  browser -->|"user message + session token"| core
  core -->|"HMAC + search / feedback"| adapter
  adapter --> cms
  core --> llm
```

**CMS アダプターがセキュリティ境界**です。現在のセッションに対してアダプターが返したコンテンツだけが、回答に使えます。

### アダプター API（エンドポイント 3 つ）

| エンドポイント | 呼び出し元 | 目的 |
|----------------|------------|------|
| `POST .../assistant/session/start` | ブラウザ | 不透明な `assistantSessionToken` を発行（CMS 認証 + 任意の CAPTCHA） |
| `POST .../assistant/search-candidates` | Assistant Core | 二段階検索：`overview` のあと `detail` |
| `POST .../assistant/feedback` | Assistant Core | 評価（`±1`）を転送 |

## 実運用の例

マカルーデジタルが運営する [Concrete CMS マニュアルサイト](https://concretecms-help.macareux.co.jp/) では、Concrete CMS 向け Atlas アダプターが本番稼働しています。

すでに Concrete CMS を使っている組織は、リファレンスアダプターを入れて、公開された契約に沿って今日からエージェント開発を始められます。

## 役割別クイックスタート

| 役割 | ここから（英語） |
|------|------------------|
| **Atlas を初めて知る** | [docs/framework.md](docs/framework.md) |
| **Assistant Core（AI エージェント）を作る** | [docs/integration-assistant-core.md](docs/integration-assistant-core.md) → [openapi/atlas-api.yaml](openapi/atlas-api.yaml) |
| **新しい CMS / サービスアダプターを書く** | [docs/building-adapters.md](docs/building-adapters.md) |
| **Concrete CMS アダプターを運用する** | [adapter/concretecms/md_atlas_adaptor/README.md](adapter/concretecms/md_atlas_adaptor/README.md) |

## リポジトリ構成

```text
atlas-framework/
├── docs/                          # アーキテクチャと統合ガイド（英語）
├── openapi/atlas-api.yaml         # HTTP 契約
├── adapter/
│   └── concretecms/
│       └── md_atlas_adaptor/      # Concrete CMS 9+ リファレンスパッケージ
├── CONTRIBUTING.md
├── SECURITY.md
└── LICENSE                        # MIT
```

## ドキュメント一覧

| ドキュメント | 内容 |
|--------------|------|
| [docs/framework.md](docs/framework.md) | アーキテクチャ仕様全文（v1.0） |
| [docs/building-adapters.md](docs/building-adapters.md) | 新しいアダプターの実装方法 |
| [docs/integration-assistant-core.md](docs/integration-assistant-core.md) | Assistant Core 開発者向けガイド |
| [openapi/atlas-api.yaml](openapi/atlas-api.yaml) | OpenAPI 3 スキーマ |
| [adapter/concretecms/md_atlas_adaptor/README.md](adapter/concretecms/md_atlas_adaptor/README.md) | Concrete CMS アダプターの導入と設定 |
| [CONTRIBUTING.md](CONTRIBUTING.md) | コントリビューション方法 |

## コントリビューション

新しいアダプター（WordPress、Drupal、ヘッドレス CMS、Salesforce、kintone など）を特に歓迎します。[CONTRIBUTING.md](CONTRIBUTING.md) と [docs/building-adapters.md](docs/building-adapters.md) を参照してください。

## ライセンス

[MIT](LICENSE) © 株式会社マカルーデジタル (Macareux Digital, Inc.)
