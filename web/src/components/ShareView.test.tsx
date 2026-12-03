import { act, fireEvent, screen } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";
import type { WishShare } from "../api/client";
import { jsonResponse, renderWithApp } from "../test/util";
import { ShareView, shareIdOf } from "./ShareView";

const fetchMock = vi.fn<typeof fetch>();
beforeEach(() => {
  fetchMock.mockReset();
  vi.stubGlobal("fetch", fetchMock);
});

function share(patch: Partial<WishShare> = {}): WishShare {
  return {
    id: 7,
    title: "Portal 2",
    image_url: "https://cdn.example.com/620/header.jpg",
    store_url: "https://store.example.com/app/620",
    votes: 3,
    available: true,
    share_url: "https://wishes.example.com/share/7",
    description: "Think with portals.",
    genres: ["Puzzle", "Action"],
    developers: ["Valve"],
    release_date: "2011-04-18",
    gamevault_url: "https://gamevault.example.com/library/42",
    ...patch,
  };
}

describe("shareIdOf", () => {
  it("accepts only /share/<id>", () => {
    expect(shareIdOf("/share/7")).toBe(7);
    expect(shareIdOf("/share/7/")).toBe(7);
    expect(shareIdOf("/share/0")).toBeNull();
    expect(shareIdOf("/share/abc")).toBeNull();
    expect(shareIdOf("/")).toBeNull();
    expect(shareIdOf("/x/share/7")).toBeNull();
  });
});

describe("ShareView", () => {
  it("shows an available wish with GameVault facts and link", async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse(share()));
    renderWithApp(<ShareView id={7} />);
    expect(await screen.findByRole("heading", { name: "Portal 2" })).toBeTruthy();
    expect(fetchMock.mock.calls[0]![0]).toBe("/api/v1/wishes/7/share");
    expect(screen.getByText("Available")).toBeTruthy();
    expect(screen.getByText("votes")).toBeTruthy();
    expect(screen.getByText("Think with portals.")).toBeTruthy();
    expect(screen.getByText("Puzzle, Action")).toBeTruthy();
    expect(screen.getByText("Valve")).toBeTruthy();
    expect(screen.getByText("Released")).toBeTruthy();
    expect(screen.getByRole("link", { name: /Open in GameVault/ }).getAttribute("href")).toBe(
      "https://gamevault.example.com/library/42",
    );
    expect(screen.getByRole("link", { name: "Go to the wishlist" }).getAttribute("href")).toBe("/");
    expect(document.title).toBe("Portal 2 · WishVault");
  });

  it("shows only the basics for a wish that is not available", async () => {
    fetchMock.mockResolvedValueOnce(
      jsonResponse(
        share({ available: false, votes: 1, description: null, genres: [], developers: [], release_date: null, gamevault_url: null }),
      ),
    );
    renderWithApp(<ShareView id={7} />);
    expect(await screen.findByText("Not available yet")).toBeTruthy();
    expect(screen.getByText("vote")).toBeTruthy();
    expect(screen.getByText(/Vote for it on the wishlist/)).toBeTruthy();
    expect(screen.queryByRole("link", { name: /Open in GameVault/ })).toBeNull();
    expect(screen.queryByText("Genres")).toBeNull();
    expect(screen.getByRole("link", { name: "Go to the wishlist" })).toBeTruthy();
  });

  it("works without GameVault facts", async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse(share({ description: null, genres: [], developers: [], release_date: null })));
    renderWithApp(<ShareView id={7} />);
    expect(await screen.findByRole("link", { name: /Open in GameVault/ })).toBeTruthy();
    expect(screen.queryByRole("term")).toBeNull();
  });

  it("shows a not-found state for unknown wishes", async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse({ error: { code: "not_found", message: "" } }, 404));
    renderWithApp(<ShareView id={9} />);
    expect(await screen.findByText("This wish does not exist (anymore).")).toBeTruthy();
    expect(screen.getByRole("link", { name: "Go to the wishlist" })).toBeTruthy();
  });

  it("offers a retry on other errors", async () => {
    fetchMock.mockResolvedValueOnce(jsonResponse({ error: { code: "internal_error", message: "" } }, 500));
    renderWithApp(<ShareView id={7} />);
    const retry = await screen.findByRole("button", { name: "Try again" });
    fetchMock.mockResolvedValueOnce(jsonResponse(share()));
    await act(async () => {
      fireEvent.click(retry);
    });
    expect(await screen.findByRole("heading", { name: "Portal 2" })).toBeTruthy();
  });
});
