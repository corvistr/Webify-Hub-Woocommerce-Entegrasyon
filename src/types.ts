export type IntegrationType = "payment" | "shipping" | "invoice";
export type IntegrationStatus = "ready" | "coming_soon";
export type FieldType =
  | "text"
  | "password"
  | "textarea"
  | "select"
  | "toggle"
  | "number"
  | "url";

export interface FieldOption {
  value: string;
  label: string;
}

export interface IntegrationField {
  key: string;
  type: FieldType;
  label: string;
  help?: string;
  placeholder?: string;
  group: string;
  options?: FieldOption[];
  secret?: boolean;
}

export interface IntegrationMeta {
  id: string;
  type: IntegrationType;
  name: string;
  description: string;
  logo: string;
  status: IntegrationStatus;
  brand: string;
  docsUrl?: string;
  fields: IntegrationField[];
}

export interface IntegrationState extends IntegrationMeta {
  enabled: boolean;
  configured: boolean;
  settings: Record<string, string>;
}

export interface ChangelogSection {
  label: string;
  items: string[];
}

export interface ChangelogRelease {
  version: string;
  date: string;
  title?: string;
  sections: ChangelogSection[];
}

export interface HubBootstrap {
  restUrl: string;
  nonce: string;
  pluginUrl: string;
  integrations: IntegrationState[];
  changelog?: ChangelogRelease[];
  stats: {
    payment: number;
    shipping: number;
    invoice: number;
    active: number;
  };
}
