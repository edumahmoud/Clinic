import { redirect } from "next/navigation";

import { readSession } from "@/lib/session";

export default async function Home() {
  const session = await readSession();

  if (session.kind === "anonymous") {
    redirect("/login");
  }

  if (session.kind === "blocked") {
    redirect(session.blocked === "phone" ? "/onboarding" : "/password");
  }

  redirect("/app");
}
